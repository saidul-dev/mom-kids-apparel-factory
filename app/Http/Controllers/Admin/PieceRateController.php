<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PieceRate;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

/**
 * Rate chart: what a piece-rate worker earns per piece of each finished
 * item at Sewing, Finishing and Blister/Poly. All rates are saved from one
 * grid; a blank cell means the item isn't paid by the piece at that stage.
 */
class PieceRateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hrm.edit|hrm.approve', only: ['index']),
            new Middleware('permission:hrm.edit', only: ['update']),
        ];
    }

    public function index()
    {
        $products = Product::where('type', 'finished_good')->where('status', true)
            ->with(['variants' => fn ($q) => $q->where('status', true)->with('attributeValues')])
            ->orderBy('name')->get(['id', 'name', 'sku', 'has_variants']);

        $all = PieceRate::all();
        // Item rates: [product_id][stage]; size rates: [variant_id][stage].
        $rates = $all->whereNull('product_variant_id')->groupBy('product_id')->map(fn ($r) => $r->pluck('rate', 'stage'));
        $sizeRates = $all->whereNotNull('product_variant_id')->groupBy('product_variant_id')->map(fn ($r) => $r->pluck('rate', 'stage'));

        return view('admin.piece-rates.index', compact('products', 'rates', 'sizeRates'));
    }

    /**
     * rates[product][stage] is the item's rate; size_rates[variant][stage] a
     * size's own rate. A blank cell clears that rate (a blank size cell means
     * the size is paid at the item's rate).
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'rates' => ['nullable', 'array'],
            'rates.*' => ['array'],
            'rates.*.*' => ['nullable', 'numeric', 'min:0'],
            'size_rates' => ['nullable', 'array'],
            'size_rates.*' => ['array'],
            'size_rates.*.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $productIds = Product::where('type', 'finished_good')->pluck('id')->flip();
        $variantProducts = ProductVariant::whereIn('id', array_keys($validated['size_rates'] ?? []))
            ->whereHas('product', fn ($q) => $q->where('type', 'finished_good'))
            ->pluck('product_id', 'id');

        DB::transaction(function () use ($validated, $productIds, $variantProducts) {
            $save = function (int $productId, ?int $variantId, array $stages) {
                foreach (PieceRate::STAGES as $stage) {
                    $rate = $stages[$stage] ?? null;
                    $match = ['product_id' => $productId, 'product_variant_id' => $variantId, 'stage' => $stage];
                    if ($rate === null || $rate === '') {
                        PieceRate::where('product_id', $productId)
                            ->where(fn ($q) => $variantId ? $q->where('product_variant_id', $variantId) : $q->whereNull('product_variant_id'))
                            ->where('stage', $stage)->delete();
                    } else {
                        PieceRate::updateOrCreate($match, ['rate' => $rate]);
                    }
                }
            };

            foreach ($validated['rates'] ?? [] as $productId => $stages) {
                if (isset($productIds[$productId])) {
                    $save((int) $productId, null, $stages);
                }
            }
            foreach ($validated['size_rates'] ?? [] as $variantId => $stages) {
                if (isset($variantProducts[$variantId])) {
                    $save((int) $variantProducts[$variantId], (int) $variantId, $stages);
                }
            }
        });

        return back()->with('success', 'Piece rates saved.');
    }
}
