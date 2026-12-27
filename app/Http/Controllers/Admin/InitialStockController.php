<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Site;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opening Quantity: stock that was already on hand before it came through
 * the software — garments per size (sellable straight away) and fabric /
 * accessories — entered with its cost per unit.
 *
 * Unlike the old one-time form, an item can be given opening quantity again
 * (e.g. an older lot of a size the factory has since cut more of); every
 * row is its own `initial_stock` movement, and the item's average cost is
 * recalculated from it. A garment entry can carry the Lot / Production No
 * it came from, kept as the movement's batch no.
 */
class InitialStockController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.create'),
        ];
    }

    public function index(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $site = Site::find($this->dutySiteId($request));

        $garments = collect();
        $materialOptions = collect();
        $recent = collect();

        if ($site) {
            $garments = $this->garments($site->id);
            $materialOptions = $this->stockItemOptions($site->id, false, 'raw_material');
            $recent = StockMovement::with(['product.stockUnit', 'productVariant', 'lot'])
                ->where('site_id', $site->id)
                ->where('type', 'initial_stock')
                ->latest('id')
                ->limit(15)
                ->get();
        }

        return view('admin.stock.initial', compact('sites', 'site', 'garments', 'materialOptions', 'recent'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'moved_at' => ['required', 'date'],
            'kind' => ['required', 'in:garment,material'],
            // Garment: one item, a row per size.
            'product_id' => ['required_if:kind,garment', 'nullable', 'integer'],
            'lot_no' => ['nullable', 'string', 'max:100'],
            'sizes' => ['nullable', 'array'],
            'sizes.*.variant_id' => ['nullable', 'integer'],
            'sizes.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'sizes.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'sizes.*.price' => ['nullable', 'numeric', 'min:0'],
            // Fabric & accessories: any number of rows.
            'materials' => ['nullable', 'array'],
            'materials.*.item' => ['nullable', 'string'],
            'materials.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'materials.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ], [
            'product_id.required_if' => 'Pick the garment.',
        ]);

        $site = Site::findOrFail($validated['site_id']);
        $entries = $validated['kind'] === 'garment'
            ? $this->garmentEntries($validated)
            : $this->materialEntries($validated);

        DB::transaction(function () use ($entries, $site, $validated) {
            foreach ($entries as $e) {
                $lot = $e['lot'] ?? (isset($e['new_lot']) ? Lot::create($e['new_lot']) : null);

                StockMovement::create([
                    'product_id' => $e['product']->id,
                    'product_variant_id' => $e['variant']?->id,
                    'lot_id' => $lot?->id,
                    'site_id' => $site->id,
                    'type' => 'initial_stock',
                    'quantity' => $e['quantity'],
                    'unit_cost' => $e['unit_cost'],
                    'note' => 'Opening quantity',
                    'moved_at' => $validated['moved_at'],
                    'created_by' => Auth::id(),
                ]);
            }
        });

        $total = collect($entries)->sum('quantity');

        return redirect()->route('stock.initial.index', ['site_id' => $site->id, 'tab' => $validated['kind']])
            ->with('success', count($entries).' line(s), '.rtrim(rtrim(number_format($total, 2), '0'), '.').' in total, added as opening quantity.');
    }

    /**
     * Every active garment with its sizes and what each has on hand here.
     */
    protected function garments(int $siteId)
    {
        $balances = StockMovement::where('site_id', $siteId)
            ->selectRaw("product_id, product_variant_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
            ->groupBy('product_id', 'product_variant_id')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->product_id.'-'.($r->product_variant_id ?? 0) => (float) $r->balance]);

        $lots = Lot::orderBy('lot_no')->get(['product_id', 'lot_no'])->groupBy('product_id');

        return Product::with(['stockUnit', 'variants' => fn ($q) => $q->where('status', true), 'variants.attributeValues'])
            ->where('type', 'finished_good')->where('status', true)
            ->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                // So each row can show the lot no it will get before saving.
                'next_base' => Lot::nextBaseNo($p),
                'lots' => ($lots[$p->id] ?? collect())->pluck('lot_no')->values()->all(),
                'unit' => $p->stockUnit?->short_name ?? 'pcs',
                'sizes' => $p->has_variants
                    ? $p->variants
                        ->sortBy(fn ($v) => $v->attributeValues->first()?->sort_order ?? 999)
                        ->values()
                        ->map(fn ($v) => [
                            'variant_id' => $v->id,
                            'label' => $v->label,
                            'suffix' => Lot::sizeSuffix($v),
                            'balance' => round($balances[$p->id.'-'.$v->id] ?? 0, 2),
                            'cost' => round((float) ($v->estimated_cost ?: $p->estimated_cost), 2),
                        ])
                    : [[
                        'variant_id' => null,
                        'label' => __('All pieces'),
                        'suffix' => Lot::sizeSuffix(null),
                        'balance' => round($balances[$p->id.'-0'] ?? 0, 2),
                        'cost' => round((float) $p->estimated_cost, 2),
                    ]],
            ]);
    }

    protected function garmentEntries(array $validated): array
    {
        $product = Product::with('variants')->where('type', 'finished_good')->find($validated['product_id']);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'Pick the garment.']);
        }

        // Typed lot no, or the item's next one (P-001-03). A lot no belongs
        // to one item — the bundle label must not point at two.
        $baseNo = Lot::baseFromInput($product, $validated['lot_no'] ?? null);
        if (Lot::where('base_no', $baseNo)->where('product_id', '!=', $product->id)->exists()) {
            throw ValidationException::withMessages(['lot_no' => "Lot {$baseNo} belongs to another item."]);
        }

        $entries = [];
        foreach ($validated['sizes'] ?? [] as $i => $row) {
            $quantity = (float) ($row['quantity'] ?? 0);
            if ($quantity <= 0) {
                continue;
            }

            $variant = null;
            if ($product->has_variants) {
                $variant = $product->variants->firstWhere('id', (int) ($row['variant_id'] ?? 0));
                if (! $variant) {
                    throw ValidationException::withMessages(["sizes.{$i}.quantity" => 'That size does not belong to this item.']);
                }
            }

            // A lot no already used for this size adds to that lot, at its
            // cost; a new one needs a cost of its own.
            $lotNo = Lot::numberFor($baseNo, $variant);
            $lot = Lot::where('lot_no', $lotNo)->first();
            if ($lot && ($lot->product_id !== $product->id || $lot->product_variant_id !== $variant?->id)) {
                throw ValidationException::withMessages(['lot_no' => "Lot {$lotNo} belongs to another item or size."]);
            }

            if (! $lot && (float) ($row['unit_cost'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["sizes.{$i}.unit_cost" => 'Enter the cost per piece.']);
            }

            $entries[] = [
                'product' => $product,
                'variant' => $variant,
                'quantity' => $quantity,
                'unit_cost' => $lot ? (float) $lot->unit_cost : (float) $row['unit_cost'],
                'lot' => $lot,
                'new_lot' => $lot ? null : [
                    'lot_no' => $lotNo,
                    'base_no' => $baseNo,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'source' => 'opening',
                    'unit_cost' => (float) $row['unit_cost'],
                    'price' => filled($row['price'] ?? null) ? (float) $row['price'] : null,
                ],
            ];
        }

        if (! $entries) {
            throw ValidationException::withMessages(['sizes' => 'Enter the quantity for at least one size.']);
        }

        return $entries;
    }

    protected function materialEntries(array $validated): array
    {
        $entries = [];
        foreach ($validated['materials'] ?? [] as $i => $row) {
            $quantity = (float) ($row['quantity'] ?? 0);
            if (blank($row['item'] ?? null) && $quantity <= 0) {
                continue; // an empty row
            }

            [$product, $variant] = $this->resolveItem($row['item'] ?? null);
            if (! $product || ! $product->isRawMaterial()) {
                throw ValidationException::withMessages(["materials.{$i}.item" => 'Pick a fabric or accessory.']);
            }
            if ($quantity <= 0) {
                throw ValidationException::withMessages(["materials.{$i}.quantity" => 'Enter the quantity.']);
            }
            if ((float) ($row['unit_cost'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["materials.{$i}.unit_cost" => 'Enter the cost per unit.']);
            }

            $entries[] = ['product' => $product, 'variant' => $variant, 'quantity' => $quantity, 'unit_cost' => (float) $row['unit_cost']];
        }

        if (! $entries) {
            throw ValidationException::withMessages(['materials' => 'Add at least one fabric or accessory.']);
        }

        return $entries;
    }
}
