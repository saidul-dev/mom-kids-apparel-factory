<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use App\Models\Site;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Garment lots — one size of one production or opening entry, with its
 * own cost and wholesale price. The price stays editable after the lot is
 * in stock; the cost never is.
 */
class LotController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show']),
            // Prices are money — the same people who write the costing.
            new Middleware('permission:production.approve', only: ['update']),
        ];
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->get('q'));
        $sites = Site::where('status', true)->orderBy('name')->get();

        $lots = Lot::with(['product.stockUnit', 'productVariant.attributeValues'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('lot_no', 'like', "%{$q}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%"))))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Stock of each lot on this page, per Site: [lot_id][site_id] => qty.
        $stock = StockMovement::whereIn('lot_id', $lots->pluck('id'))
            ->selectRaw("lot_id, site_id, SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) as balance")
            ->groupBy('lot_id', 'site_id')
            ->get()
            ->groupBy('lot_id')
            ->map(fn ($rows) => $rows->pluck('balance', 'site_id')->map(fn ($b) => (float) $b));

        return view('admin.lots.index', [
            'lots' => $lots,
            'sites' => $sites,
            'stock' => $stock,
            'q' => $q,
            'seesCost' => $request->user()->can('production.approve'),
        ]);
    }

    public function show(Request $request, Lot $lot)
    {
        $lot->load(['product.stockUnit', 'productVariant.attributeValues', 'productionOrder.cutting']);
        $movements = $lot->movements()->with(['site', 'createdBy'])->orderByDesc('moved_at')->orderByDesc('id')->get();
        $stock = $movements->groupBy('site_id')->map(fn ($rows) => [
            'site' => $rows->first()->site,
            'balance' => $rows->sum(fn ($m) => $m->direction === 'in' ? (float) $m->quantity : -(float) $m->quantity),
        ]);

        return view('admin.lots.show', [
            'lot' => $lot,
            'movements' => $movements,
            'stock' => $stock,
            'seesCost' => $request->user()->can('production.approve'),
        ]);
    }

    public function update(Request $request, Lot $lot)
    {
        $validated = $request->validate([
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $lot->update(['price' => $validated['price'] ?? null]);

        return back()->with('success', "{$lot->lot_no}: price saved.");
    }
}
