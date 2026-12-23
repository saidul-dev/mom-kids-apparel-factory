<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Site;
use App\Models\StockMovement;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class InternalConsumptionController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.edit'),
        ];
    }

    /**
     * Single-item deduction against the stock_movements ledger for goods
     * used internally (office/self-use), not sold — see
     * docs/inventory-movement-types.md. Unlike Stock Adjustment this also
     * posts a Debit internal_consumption_expense / Credit inventory voucher
     * (see store()), since a deliberate consumption is a real cost, not a
     * count correction.
     */
    public function index(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $site = Site::find($this->dutySiteId($request));

        $items = collect();
        $product = null;
        $variant = null;
        $balance = 0;
        $avgCost = 0;

        if ($site) {
            $items = $this->movableOptions($site->id)->map(fn ($o) => (object) $o);

            [$product, $variant, $lot] = $this->resolveItem($request->string('item'));

            if ($product) {
                $balance = $this->onHand($site->id, $product, $variant, $lot);
                $avgCost = $this->unitCostOf($product, $variant, $lot);
            }
        }

        return view('admin.stock.internal-consumption', [
            'sites' => $sites,
            'site' => $site,
            'items' => $items,
            'selectedItem' => $request->string('item')->toString(),
            'product' => $product,
            'variant' => $variant,
            'balance' => $balance,
            'avgCost' => $avgCost,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'item' => ['required', 'string'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'note' => ['required', 'string', 'max:1000'],
            'batch_no' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'serial_no' => ['nullable', 'string', 'max:100'],
            'moved_at' => ['required', 'date'],
        ]);

        [$product, $variant, $lot] = $this->resolveItem($validated['item']);

        if (! $product) {
            throw ValidationException::withMessages(['item' => 'Pick a valid product or variant.']);
        }

        if (! $lot && $product->type === 'finished_good') {
            throw ValidationException::withMessages(['item' => 'Garments move by lot — pick the lot.']);
        }

        $balance = $this->onHand((int) $validated['site_id'], $product, $variant, $lot);

        if ($validated['quantity'] > $balance) {
            throw ValidationException::withMessages([
                'quantity' => "Cannot consume more than the current stock ({$balance}).",
            ]);
        }

        // Never trust a client-supplied cost — an out movement is valued at
        // its lot's cost, or the item's current weighted-average cost.
        $unitCost = $this->unitCostOf($product, $variant, $lot);

        $movement = StockMovement::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'lot_id' => $lot?->id,
            'site_id' => $validated['site_id'],
            'type' => 'internal_consumption',
            'quantity' => $validated['quantity'],
            'unit_cost' => $unitCost,
            'batch_no' => $validated['batch_no'] ?? null,
            'expiry_date' => $validated['expiry_date'] ?? null,
            'serial_no' => $validated['serial_no'] ?? null,
            'note' => $validated['note'],
            'moved_at' => $validated['moved_at'],
            'created_by' => Auth::id(),
        ]);

        $label = $lot ? "{$lot->lot_no} {$product->name}" : ($variant ? "{$product->name} — {$variant->label}" : $product->name);
        $costValue = round($validated['quantity'] * $unitCost, 2);

        // Nothing costed yet (fresh item, never had a costed "in" movement)
        // — the stock still drops, there's just no financial entry to post.
        if ($costValue > 0) {
            LedgerService::post([
                'type' => 'internal_consumption',
                'date' => $validated['moved_at'],
                'site_id' => $validated['site_id'],
                'narration' => "Internal consumption — {$label}",
                'reference' => $movement,
                'created_by' => Auth::id(),
                'lines' => [
                    ['account' => 'internal_consumption_expense', 'debit' => $costValue, 'credit' => 0],
                    ['account' => 'inventory', 'debit' => 0, 'credit' => $costValue],
                ],
            ]);
        }

        return redirect()->route('stock.internal-consumption.index', ['site_id' => $validated['site_id']])
            ->with('success', "Internal consumption recorded for {$label}.");
    }



}
