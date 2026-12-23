<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Site;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockAdjustmentController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.edit'),
        ];
    }

    /**
     * Single-item correction against the stock_movements ledger: pick a
     * Site, then a product or variant, see its current balance, and post
     * one adjustment_in/adjustment_out movement for the difference.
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
                // A lot's own cost; otherwise the item's weighted-average
                // cost, kept in sync by StockMovement::recalculateAverageCost().
                $avgCost = $this->unitCostOf($product, $variant, $lot);
            }
        }

        return view('admin.stock.adjustment', [
            'sites' => $sites,
            'site' => $site,
            'items' => $items,
            'selectedItem' => $request->string('item')->toString(),
            'product' => $product,
            'variant' => $variant,
            'lot' => $lot ?? null,
            'balance' => $balance,
            'avgCost' => $avgCost,
            'reasons' => StockMovement::REASONS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'item' => ['required', 'string'],
            'direction' => ['required', 'in:in,out'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            // Required for Additions — every unit added needs a known cost
            // to keep the item's average cost meaningful. Deductions don't
            // carry a cost (they're valued at whatever the average already is).
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', Rule::in(array_keys(StockMovement::REASONS))],
            'note' => ['nullable', 'string', 'max:1000'],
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

        // A lot moves at its own cost; any other addition needs a cost.
        if ($lot) {
            $validated['unit_cost'] = (float) $lot->unit_cost;
        } elseif ($validated['direction'] === 'in' && ! isset($validated['unit_cost'])) {
            throw ValidationException::withMessages(['unit_cost' => 'Enter the cost per unit of what is being added.']);
        }

        $balance = $this->onHand((int) $validated['site_id'], $product, $variant, $lot);

        if ($validated['direction'] === 'out' && $validated['quantity'] > $balance) {
            throw ValidationException::withMessages([
                'quantity' => "Cannot deduct more than the current stock ({$balance}).",
            ]);
        }

        StockMovement::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'lot_id' => $lot?->id,
            'site_id' => $validated['site_id'],
            'type' => $validated['direction'] === 'in' ? 'adjustment_in' : 'adjustment_out',
            'reason' => $validated['reason'],
            'quantity' => $validated['quantity'],
            'unit_cost' => $validated['unit_cost'] ?? null,
            'batch_no' => $validated['batch_no'] ?? null,
            'expiry_date' => $validated['expiry_date'] ?? null,
            'serial_no' => $validated['serial_no'] ?? null,
            'note' => $validated['note'] ?? null,
            'moved_at' => $validated['moved_at'],
            'created_by' => Auth::id(),
        ]);

        $label = $lot ? $lot->lot_no : ($variant ? "{$product->name} — {$variant->label}" : $product->name);

        return redirect()->route('stock.adjustment.index', ['site_id' => $validated['site_id']])
            ->with('success', "Stock adjustment saved for {$label}.");
    }



}
