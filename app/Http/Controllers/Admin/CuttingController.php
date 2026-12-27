<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Cutting;
use App\Models\Lot;
use App\Models\CuttingFabric;
use App\Models\Product;
use App\Models\ProductionCostLine;
use App\Models\ProductionOrder;
use App\Models\ProductVariant;
use App\Models\Site;
use App\Models\StockMovement;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\CompressedImage;

/**
 * Cutting: one finished item cut in several sizes from several fabrics
 * (P-001-01, from the item's code). Each size becomes its own production
 * lot (P-001-01-14-16) that then moves through Sewing → Finishing →
 * Blister/Poly on the production page. Each size lot carries a
 * hand-written costing that becomes its finished-stock cost.
 * See docs/garments-production.md.
 *
 * Stock/ledger side-effects of saving a cutting:
 * - one `production_consumption` out per fabric at its average cost,
 *   referenced to the cutting; Debit Work in Progress / Credit Inventory;
 * - each fabric is split over the size lots by pieces cut
 *   (production_materials), so every lot carries its share of WIP.
 */
class CuttingController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:production.view', only: ['index', 'show']),
            new Middleware('permission:production.create', only: ['create', 'store', 'updateFabricImage', 'updateDesignImage']),
            new Middleware('permission:production.approve', only: ['editCosting', 'updateCosting']),
        ];
    }

    /**
     * Every cutting, newest first: item, its lot series, sizes, pieces and
     * how far they have got. Search by cutting no, lot no or item.
     */
    public function index(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $siteId = $this->dutySiteId($request);
        $search = trim((string) $request->get('q'));

        $cuttings = Cutting::with([
            'site', 'product', 'createdBy',
            'fabrics.product.stockUnit', 'fabrics.productVariant.attributeValues',
            'productionOrders.productVariant.attributeValues', 'productionOrders.lot', 'productionOrders.costLines',
        ])
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('cutting_no', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('productionOrders', fn ($q) => $q->where('production_no', 'like', "%{$search}%"));
            }))
            ->orderByDesc('cutting_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // Pieces at each stage, per cutting, in one query.
        $sums = DB::table('production_stage_entries')
            ->join('production_orders', 'production_orders.id', '=', 'production_stage_entries.production_order_id')
            ->whereIn('production_orders.cutting_id', $cuttings->pluck('id'))
            ->selectRaw('production_orders.cutting_id, production_stage_entries.stage, SUM(production_stage_entries.quantity) as total')
            ->groupBy('production_orders.cutting_id', 'production_stage_entries.stage')
            ->get()
            ->groupBy('cutting_id');

        $totals = $cuttings->getCollection()->mapWithKeys(function (Cutting $cutting) use ($sums) {
            $s = ($sums[$cutting->id] ?? collect())->pluck('total', 'stage');

            return [$cutting->id => collect(ProductionOrder::STAGES)->map(fn ($l, $stage) => (float) ($s[$stage] ?? 0))->all()];
        });

        return view('admin.cuttings.index', [
            'cuttings' => $cuttings,
            'totals' => $totals,
            'sites' => $sites,
            'siteId' => $siteId,
            'search' => $search,
            'seesCost' => $request->user()->can('production.approve'),
        ]);
    }

    public function create(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $site = Site::find($this->dutySiteId($request));

        $sizeAttribute = Attribute::with('values')->where('name', 'Size')->first();
        $sizeValues = $sizeAttribute
            ? $sizeAttribute->values->sortBy([['sort_order', 'asc'], ['id', 'asc']])->map(fn ($v) => ['id' => $v->id, 'value' => $v->value])->values()
            : collect();

        $products = Product::with(['variants' => fn ($q) => $q->where('status', true), 'variants.attributeValues'])
            ->where('type', 'finished_good')
            ->where('status', true)
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) use ($sizeAttribute) {
                $variants = $p->variants
                    ->sortBy(fn ($v) => $v->attributeValues->min('sort_order') * 100000 + $v->id)
                    ->values();
                // New sizes can be added from here only when every variant is
                // a plain size (no colour/size combinations to guess).
                $sizeOnly = $sizeAttribute && $variants->every(
                    fn ($v) => $v->attributeValues->count() === 1 && $v->attributeValues->first()->attribute_id === $sizeAttribute->id
                );

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'image' => $p->image_url ?? null,
                    'has_variants' => (bool) $p->has_variants,
                    'next_no' => Lot::nextBaseNo($p),
                    'can_add_sizes' => $sizeOnly,
                    'sizes' => $variants->map(fn ($v) => [
                        'variant_id' => $v->id,
                        'size_value_id' => $v->attributeValues->first()?->id,
                        'label' => $v->label,
                    ])->values(),
                ];
            });

        $fabricOptions = $site ? $this->stockItemOptions($site->id, true, 'raw_material', 'fabric') : collect();
        if (! $request->user()->can('production.approve')) {
            $fabricOptions = $fabricOptions->map(fn ($o) => Arr::except($o, ['cost', 'price']));
        }

        return view('admin.cuttings.create', [
            'sites' => $sites,
            'site' => $site,
            'products' => $products,
            'sizeValues' => $sizeValues,
            'fabricOptions' => $fabricOptions,
            'nextCuttingNo' => Cutting::nextNumber(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'cutting_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'sizes' => ['required', 'array'],
            'sizes.*.variant_id' => ['nullable', 'integer'],
            'sizes.*.size_value_id' => ['nullable', 'integer'],
            'sizes.*.pcs' => ['nullable', 'integer', 'min:0'],
            'fabrics' => ['required', 'array', 'min:1'],
            'fabrics.*.item' => ['required', 'string', 'distinct'],
            'fabrics.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'fabrics.*.image' => ['nullable', 'image', 'max:20480'],
        ], [
            'fabrics.required' => 'Add the fabric used for this cutting.',
            'fabrics.*.item.distinct' => 'A fabric is listed twice.',
        ]);

        $product = Product::where('type', 'finished_good')->where('status', true)->find($validated['product_id']);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'Pick the finished item being cut.']);
        }

        $rows = collect($validated['sizes'])->filter(fn ($r) => (int) ($r['pcs'] ?? 0) > 0)->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['sizes' => 'Enter the pieces cut for at least one size.']);
        }

        $site = Site::findOrFail($validated['site_id']);
        $fabrics = $this->resolveMaterials($validated['fabrics'], $site, 'fabrics');
        foreach ($fabrics as $i => $m) {
            if (! $m['product']->isFabric()) {
                throw ValidationException::withMessages(["fabrics.{$i}.item" => "{$m['product']->name} is an accessory, not a fabric."]);
            }
        }

        // Photos are stored before the transaction; a failure there leaves
        // only orphan files, never half a cutting.
        $images = [];
        foreach ($validated['fabrics'] as $i => $row) {
            if ($request->hasFile("fabrics.{$i}.image")) {
                $images[$i] = CompressedImage::store($request->file("fabrics.{$i}.image"), 'cuttings');
            }
        }

        $cutting = DB::transaction(function () use ($validated, $product, $rows, $site, $fabrics, $images) {
            $sizes = $this->resolveSizes($product, $rows);

            // The cutting is CUT-000001; its size lots are numbered from the
            // item's code, e.g. P-001-01-14-16.
            $baseNo = Lot::nextBaseNo($product);
            $cutting = Cutting::create([
                'cutting_no' => Cutting::nextNumber(),
                'site_id' => $site->id,
                'product_id' => $product->id,
                'cutting_date' => $validated['cutting_date'],
                'note' => $validated['note'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $issuedValue = 0;
            foreach (array_values($fabrics) as $i => $m) {
                $cutting->fabrics()->create([
                    'product_id' => $m['product']->id,
                    'product_variant_id' => $m['variant']?->id,
                    'quantity' => $m['quantity'],
                    'unit_cost' => $m['unit_cost'],
                    'image_path' => $images[array_keys($validated['fabrics'])[$i]] ?? null,
                ]);

                StockMovement::create([
                    'product_id' => $m['product']->id,
                    'product_variant_id' => $m['variant']?->id,
                    'site_id' => $site->id,
                    'type' => 'production_consumption',
                    'quantity' => $m['quantity'],
                    'unit_cost' => $m['unit_cost'],
                    'note' => "{$cutting->cutting_no} — Cutting",
                    'moved_at' => $validated['cutting_date'],
                    'created_by' => Auth::id(),
                    'reference_type' => Cutting::class,
                    'reference_id' => $cutting->id,
                ]);

                $issuedValue += $m['quantity'] * $m['unit_cost'];
            }

            $issuedValue = round($issuedValue, 2);
            if ($issuedValue > 0) {
                LedgerService::post([
                    'type' => 'production',
                    'date' => $validated['cutting_date'],
                    'site_id' => $site->id,
                    'narration' => "Fabric issued to {$cutting->cutting_no} ({$product->name})",
                    'reference' => $cutting,
                    'created_by' => Auth::id(),
                    'lines' => [
                        ['account' => 'work_in_progress', 'debit' => $issuedValue, 'credit' => 0],
                        ['account' => 'inventory', 'debit' => 0, 'credit' => $issuedValue],
                    ],
                ]);
            }

            $totalPcs = array_sum(array_column($sizes, 'pcs'));
            $allocated = [];
            foreach ($sizes as $s => $size) {
                $lotNo = Lot::numberFor($baseNo, $size['variant']);
                $order = ProductionOrder::create([
                    'production_no' => $lotNo,
                    'cutting_id' => $cutting->id,
                    'site_id' => $site->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $size['variant']?->id,
                    'start_date' => $validated['cutting_date'],
                    'status' => 'in_progress',
                    'created_by' => Auth::id(),
                ]);

                // The bundle's number from cutting to sale — its cost and
                // price are filled in at costing.
                Lot::create([
                    'lot_no' => $lotNo,
                    'base_no' => $baseNo,
                    'product_id' => $product->id,
                    'product_variant_id' => $size['variant']?->id,
                    'production_order_id' => $order->id,
                    'source' => 'production',
                ]);

                $entry = $order->stageEntries()->create([
                    'stage' => 'cutting',
                    'quantity' => $size['pcs'],
                    'entry_date' => $validated['cutting_date'],
                    'created_by' => Auth::id(),
                ]);

                // This size's share of each fabric, by pieces; the last size
                // takes the remainder so the shares add up exactly.
                $last = $s === array_key_last($sizes);
                foreach (array_values($fabrics) as $f => $m) {
                    $share = $last
                        ? round($m['quantity'] - ($allocated[$f] ?? 0), 4)
                        : round($m['quantity'] * $size['pcs'] / $totalPcs, 4);
                    $allocated[$f] = ($allocated[$f] ?? 0) + $share;

                    $entry->materials()->create([
                        'production_order_id' => $order->id,
                        'product_id' => $m['product']->id,
                        'product_variant_id' => $m['variant']?->id,
                        'quantity' => $share,
                        'unit_cost' => $m['unit_cost'],
                    ]);
                }
            }

            return $cutting;
        });

        return redirect()->route('cuttings.show', $cutting)
            ->with('success', "Cutting {$cutting->cutting_no} saved — ".$rows->sum('pcs').' pcs in '.$rows->count().' size(s).');
    }

    public function show(Request $request, Cutting $cutting)
    {
        $cutting->load([
            'site', 'product', 'createdBy',
            'fabrics.product.stockUnit', 'fabrics.productVariant.attributeValues',
            'productionOrders.productVariant.attributeValues',
            'productionOrders.costLines',
            'productionOrders.lot',
        ]);

        $orders = $cutting->productionOrders
            ->sortBy(fn ($o) => ($o->productVariant?->attributeValues->min('sort_order') ?? 0) * 100000 + $o->id)
            ->values();

        $sums = DB::table('production_stage_entries')
            ->whereIn('production_order_id', $orders->pluck('id'))
            ->selectRaw('production_order_id, stage, SUM(quantity) as total')
            ->groupBy('production_order_id', 'stage')
            ->get()
            ->groupBy('production_order_id');

        $lots = $orders->map(function (ProductionOrder $order) use ($sums) {
            $s = ($sums[$order->id] ?? collect())->pluck('total', 'stage');
            $totals = collect(ProductionOrder::STAGES)->map(fn ($l, $stage) => (float) ($s[$stage] ?? 0))->all();

            return [
                'order' => $order,
                'totals' => $totals,
                'current' => $order->currentlyAt($totals),
                'costPerPiece' => $order->costPerPiece(),
                'locked' => ! $order->isOpen() || $totals[ProductionOrder::FINAL_STAGE] > 0,
            ];
        });

        return view('admin.cuttings.show', [
            'cutting' => $cutting,
            'lots' => $lots,
            'totalPcs' => $lots->sum(fn ($l) => $l['totals']['cutting']),
            'seesCost' => $request->user()->can('production.approve'),
            // For each size's costing drawer.
            'itemNames' => ProductionCostLine::itemNames(),
        ]);
    }

    /**
     * Add, replace or remove the photo of one fabric, from any device.
     */
    public function updateFabricImage(Request $request, Cutting $cutting, CuttingFabric $fabric)
    {
        abort_unless($fabric->cutting_id === $cutting->id, 404);

        $request->validate([
            'image' => ['nullable', 'required_without:remove', 'image', 'max:20480'],
            'remove' => ['nullable', 'boolean'],
        ]);

        $old = $fabric->image_path;
        $fabric->update([
            'image_path' => $request->hasFile('image') ? CompressedImage::store($request->file('image'), 'cuttings') : null,
        ]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', $fabric->image_path ? 'Fabric photo saved.' : 'Fabric photo removed.');
    }

    /**
     * Add, replace or remove a size lot's design photo.
     */
    public function updateDesignImage(Request $request, ProductionOrder $productionOrder)
    {
        $request->validate([
            'image' => ['nullable', 'required_without:remove', 'image', 'max:20480'],
            'remove' => ['nullable', 'boolean'],
        ]);

        $old = $productionOrder->design_image_path;
        $productionOrder->update([
            'design_image_path' => $request->hasFile('image') ? CompressedImage::store($request->file('image'), 'designs') : null,
        ]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', $productionOrder->design_image_path ? 'Design photo saved.' : 'Design photo removed.');
    }

    public function editCosting(ProductionOrder $productionOrder)
    {
        $productionOrder->load(['cutting', 'product', 'productVariant.attributeValues', 'costLines', 'lot']);
        $totals = $productionOrder->stageTotals();

        return view('admin.cuttings.costing', [
            'order' => $productionOrder,
            'pcs' => $totals['cutting'],
            'locked' => $productionOrder->costingLocked(),
            'itemNames' => ProductionCostLine::itemNames(),
        ]);
    }

    public function updateCosting(Request $request, ProductionOrder $productionOrder)
    {
        if ($productionOrder->costingLocked()) {
            return back()->with('error', 'This size is already in finished stock — its costing can no longer change.');
        }

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.name' => ['required', 'string', 'max:100'],
            'lines.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            // Wholesale price per piece of this lot — optional, can be set later.
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], [
            'lines.required' => 'Add at least one cost.',
            'lines.*.name.required' => 'Give every cost a name.',
            'lines.*.amount.required' => 'Enter an amount for every cost.',
        ]);

        DB::transaction(function () use ($productionOrder, $validated) {
            $productionOrder->costLines()->delete();
            foreach (array_values($validated['lines']) as $i => $line) {
                $productionOrder->costLines()->create([
                    'name' => trim($line['name']),
                    'amount' => round((float) $line['amount'], 2),
                    'sort_order' => $i,
                ]);
            }
            $productionOrder->lot?->update(['price' => $validated['price'] ?? null]);
        });

        // Back to the page the drawer was opened on: the production page, or the cutting.
        $redirect = $productionOrder->cutting_id && $request->input('_back') !== 'production'
            ? redirect()->route('cuttings.show', $productionOrder->cutting_id)
            : redirect()->route('production-orders.show', $productionOrder);

        return $redirect->with('success', 'Costing saved — '.number_format($productionOrder->fresh()->costPerPiece(), 2).' per pc.');
    }

    /**
     * Turn the submitted size rows into [variant|null, pcs] pairs, creating
     * the variant for a size the item doesn't have yet.
     */
    protected function resolveSizes(Product $product, $rows): array
    {
        $variants = $product->variants()->with('attributeValues')->get()->keyBy('id');
        $sizeAttribute = Attribute::where('name', 'Size')->first();
        $sizes = [];
        $seen = [];

        $sized = $rows->contains(fn ($r) => ! empty($r['variant_id']) || ! empty($r['size_value_id']));
        if ($sized && $rows->contains(fn ($r) => empty($r['variant_id']) && empty($r['size_value_id']))) {
            throw ValidationException::withMessages(['sizes' => 'Give every row a size, or cut it without sizes.']);
        }

        foreach ($rows as $i => $row) {
            $pcs = (int) $row['pcs'];
            $variant = null;

            if (! empty($row['variant_id'])) {
                $variant = $variants->get($row['variant_id']);
                if (! $variant || ! $variant->status) {
                    throw ValidationException::withMessages(["sizes.{$i}.pcs" => 'That size does not belong to this item.']);
                }
            } elseif (! empty($row['size_value_id'])) {
                $value = $sizeAttribute?->values()->find($row['size_value_id']);
                if (! $value) {
                    throw ValidationException::withMessages(["sizes.{$i}.pcs" => 'Unknown size.']);
                }
                $variant = $variants->first(fn ($v) => $v->attributeValues->contains('id', $value->id))
                    ?? $this->createSizeVariant($product, $sizeAttribute, $value);
            } elseif ($product->has_variants || $sized) {
                throw ValidationException::withMessages(['sizes' => 'Pick a size for every row.']);
            }

            $key = $variant?->id ?? 0;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['sizes' => 'A size is listed twice.']);
            }
            $seen[$key] = true;
            $sizes[] = ['variant' => $variant, 'pcs' => $pcs];
        }

        return $sizes;
    }

    protected function createSizeVariant(Product $product, Attribute $sizeAttribute, $value): ProductVariant
    {
        if (! $product->has_variants) {
            if (StockMovement::where('product_id', $product->id)->whereNull('product_variant_id')->exists()) {
                throw ValidationException::withMessages([
                    'sizes' => "{$product->name} already has stock without sizes — add sizes from the product page first.",
                ]);
            }
            $product->update(['has_variants' => true]);
        }

        $base = "{$product->sku}-".Str::upper(Str::slug($value->value));
        $sku = $base;
        for ($n = 2; ProductVariant::where('sku', $sku)->exists(); $n++) {
            $sku = "{$base}-{$n}";
        }

        $variant = $product->variants()->create([
            'sku' => $sku,
            'selling_price' => $product->selling_price,
            'estimated_cost' => 0,
            'status' => true,
        ]);
        $variant->update(['barcode' => Product::internalBarcode('21', $variant->id)]);
        $variant->attributeValues()->attach($value->id, ['attribute_id' => $sizeAttribute->id]);

        return $variant->load('attributeValues');
    }
}
