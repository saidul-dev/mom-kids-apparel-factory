<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\SalesOrder;
use App\Models\Site;
use App\Models\StockMovement;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Customer orders out of the Factory or the wholesale Outlet — see
 * docs/garments-production.md. Order → Deliver (stock out + bill the
 * customer), with Cancel as the only other exit from pending.
 */
class SalesOrderController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:sales.view', only: ['index', 'show', 'print']),
            // Taking money for an order is part of selling, like taking it with the order.
            new Middleware('permission:sales.create', only: ['create', 'store', 'lotLookup', 'receivePayment']),
            new Middleware('permission:sales.approve', only: ['deliver']),
            new Middleware('permission:sales.edit', only: ['cancel']),
        ];
    }

    public function index(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $customers = Party::where('is_customer', true)->orderBy('name')->get(['id', 'name']);
        $siteId = $this->dutySiteId($request);
        $partyId = $request->filled('party_id') ? $request->integer('party_id') : null;
        $status = $request->get('status');

        $orders = SalesOrder::with(['site', 'party'])
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->when($partyId, fn ($q) => $q->where('party_id', $partyId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.sales-orders.index', compact('orders', 'sites', 'customers', 'siteId', 'partyId', 'status'));
    }

    public function create(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $customers = Party::where('is_customer', true)->where('status', true)->orderBy('name')->get(['id', 'name']);
        $site = Site::find($this->dutySiteId($request));

        // Garments are sold by lot. Every lot is orderable (an order can be
        // taken before production finishes) — stock is only enforced on delivery.
        $itemOptions = $site ? $this->lotOptions($site->id) : collect();
        if (! $request->user()->can('production.approve')) {
            $itemOptions = $itemOptions->map(fn ($o) => array_merge($o, ['cost' => null]));
        }

        // Where money taken with the order goes — Cash in Hand first.
        $accounts = LedgerAccount::where('group', 'cash_bank')->where('status', true)
            ->orderByRaw("code = 'cash_in_hand' desc")->orderBy('name')->get(['id', 'name']);

        return view('admin.sales-orders.create', compact('sites', 'customers', 'site', 'itemOptions', 'accounts'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'order_date' => ['required', 'date'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item' => ['required', 'string', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            // Money taken with the order: nothing, part of it, or all of it.
            'payment_status' => ['nullable', Rule::in(['due', 'partial', 'paid'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'ledger_account_id' => ['nullable', 'integer'],
        ]);

        $party = Party::findOrFail($validated['party_id']);
        if (! $party->is_customer) {
            throw ValidationException::withMessages(['party_id' => 'Pick a party marked as a Customer.']);
        }

        $rows = [];
        foreach ($validated['items'] as $i => $row) {
            [$product, $variant, $lot] = $this->resolveItem($row['item']);

            if (! $lot || $product->isRawMaterial()) {
                throw ValidationException::withMessages(["items.{$i}.item" => 'Pick a lot — scan or type its lot no.']);
            }

            $rows[] = [
                'product' => $product,
                'variant' => $variant,
                'lot' => $lot,
                'quantity' => (float) $row['quantity'],
                'unit_price' => round((float) $row['unit_price'], 2),
                'line_total' => round((float) $row['quantity'] * (float) $row['unit_price'], 2),
            ];
        }

        $subtotal = round(array_sum(array_column($rows, 'line_total')), 2);
        $discount = round((float) ($validated['discount'] ?? 0), 2);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the subtotal.']);
        }

        $total = round($subtotal - $discount, 2);
        [$paid, $account] = $this->paymentTaken($validated, $total);

        $order = DB::transaction(function () use ($validated, $rows, $subtotal, $discount, $party, $paid, $account) {
            $order = SalesOrder::create([
                'order_no' => 'PENDING',
                'site_id' => $validated['site_id'],
                'party_id' => $party->id,
                'order_date' => $validated['order_date'],
                'status' => 'pending',
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => round($subtotal - $discount, 2),
                'note' => $validated['note'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $order->update(['order_no' => 'SO-'.str_pad($order->id, 6, '0', STR_PAD_LEFT)]);

            if ($paid > 0) {
                $this->collect($order, $party, $account, $paid);
            }

            foreach ($rows as $row) {
                $order->items()->create([
                    'product_id' => $row['product']->id,
                    'product_variant_id' => $row['variant']?->id,
                    'lot_id' => $row['lot']->id,
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'line_total' => $row['line_total'],
                ]);
            }

            return $order;
        });

        return redirect()->route('sales-orders.show', $order)
            ->with('success', "Order {$order->order_no} created — deliver it once the goods are ready.");
    }

    /**
     * What was paid with the order and into which cash/bank account.
     *
     * @return array{0: float, 1: ?LedgerAccount}
     */
    protected function paymentTaken(array $validated, float $total): array
    {
        $status = $validated['payment_status'] ?? 'due';
        if ($status === 'due' || $total <= 0) {
            return [0.0, null];
        }

        $paid = $status === 'paid' ? $total : round((float) ($validated['paid_amount'] ?? 0), 2);
        if ($status === 'partial' && ($paid <= 0 || $paid >= $total)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'A part payment is more than 0 and less than the order total ('.number_format($total, 2).').',
            ]);
        }

        $account = LedgerAccount::where('group', 'cash_bank')->where('status', true)
            ->find($validated['ledger_account_id'] ?? null);
        if (! $account) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Pick where the money was received (cash or bank).']);
        }

        return [$paid, $account];
    }

    /**
     * Book the money as a collection from the customer. Taken before
     * delivery it leaves them in credit; delivery's bill then nets it off.
     */
    protected function collect(SalesOrder $order, Party $party, LedgerAccount $account, float $amount, ?string $date = null): Collection
    {
        $date ??= $order->order_date->toDateString();
        $collection = Collection::create([
            'collection_no' => 'PENDING',
            'party_id' => $party->id,
            'sales_order_id' => $order->id,
            'ledger_account_id' => $account->id,
            'amount' => $amount,
            'waiver' => 0,
            'collection_date' => $date,
            'note' => "For order {$order->order_no}",
            'created_by' => Auth::id(),
        ]);
        $collection->update(['collection_no' => 'COL-'.str_pad($collection->id, 6, '0', STR_PAD_LEFT)]);

        LedgerService::post([
            'type' => 'payment_in',
            'date' => $date,
            'site_id' => $account->site_id ?? $order->site_id,
            'narration' => "Collection from {$party->name} ({$collection->collection_no}) with order {$order->order_no}",
            'reference' => $collection,
            'created_by' => Auth::id(),
            'lines' => [
                ['account' => $account, 'debit' => $amount],
                ['account' => 'accounts_receivable', 'party_id' => $party->id, 'credit' => $amount],
            ],
        ]);

        return $collection;
    }

    /**
     * Scanner / typed lot no → the lot as a cart option (case and spaces
     * ignored), or 404.
     */
    public function lotLookup(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'lot_no' => ['required', 'string', 'max:100'],
        ]);

        $lotNo = strtoupper(trim($validated['lot_no']));
        $option = $this->lotOptions((int) $validated['site_id'])->firstWhere('lot_no', $lotNo);

        return $option
            ? response()->json($option)
            : response()->json(['message' => __('Lot :lot not found.', ['lot' => $lotNo])], 404);
    }

    public function show(SalesOrder $salesOrder)
    {
        $salesOrder->load([
            'site', 'party', 'createdBy', 'deliveredBy', 'ledgerTransactions', 'collections',
            'items.product.stockUnit', 'items.productVariant.attributeValues', 'items.lot',
        ]);

        // Live stock per line, so the screen shows what's short before
        // anyone tries to deliver.
        $balances = $salesOrder->items->mapWithKeys(fn ($item) => [
            $item->id => $item->lot
                ? $item->lot->balanceAt($salesOrder->site_id)
                : StockMovement::balanceFor($item->product_id, $item->product_variant_id, $salesOrder->site_id),
        ]);

        $accounts = LedgerAccount::where('group', 'cash_bank')->where('status', true)
            ->orderByRaw("code = 'cash_in_hand' desc")->orderBy('name')->get(['id', 'name']);

        return view('admin.sales-orders.show', ['order' => $salesOrder, 'balances' => $balances, 'accounts' => $accounts]);
    }

    /**
     * Ship the order: one `sale` out per line at the order's Site, valued
     * at the line's lot cost, then bill the customer —
     * Debit Accounts Receivable (+ Discount Allowed) / Credit Sales Revenue,
     * and Debit COGS / Credit Inventory.
     */
    public function deliver(SalesOrder $salesOrder)
    {
        if ($salesOrder->status !== 'pending') {
            return back()->with('error', 'Only a pending order can be delivered.');
        }

        $salesOrder->load(['items.product', 'items.productVariant', 'items.lot', 'party', 'site']);

        foreach ($salesOrder->items as $item) {
            $balance = $item->lot->balanceAt($salesOrder->site_id);

            if ((float) $item->quantity > $balance) {
                $label = "{$item->lot->lot_no} ({$this->itemLabel($item->product, $item->productVariant)})";

                return back()->with('error', "{$label}: only {$balance} in stock at {$salesOrder->site->name}.");
            }
        }

        DB::transaction(function () use ($salesOrder) {
            $date = now()->toDateString();
            $costTotal = 0;

            foreach ($salesOrder->items as $item) {
                // Lot-true profit: each line leaves at its own lot's cost.
                $unitCost = (float) $item->lot->unit_cost;
                $item->update(['unit_cost' => $unitCost]);

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'lot_id' => $item->lot_id,
                    'site_id' => $salesOrder->site_id,
                    'type' => 'sale',
                    'quantity' => $item->quantity,
                    'unit_cost' => $unitCost,
                    'moved_at' => $date,
                    'created_by' => Auth::id(),
                    'reference_type' => SalesOrder::class,
                    'reference_id' => $salesOrder->id,
                ]);

                $costTotal += (float) $item->quantity * $unitCost;
            }

            $total = (float) $salesOrder->total;
            $discount = (float) $salesOrder->discount;

            if ((float) $salesOrder->subtotal > 0) {
                $lines = [
                    ['account' => 'accounts_receivable', 'party_id' => $salesOrder->party_id, 'debit' => $total, 'credit' => 0],
                    ['account' => 'sales_revenue', 'debit' => 0, 'credit' => (float) $salesOrder->subtotal],
                ];
                if ($discount > 0) {
                    $lines[] = ['account' => 'discount_allowed', 'debit' => $discount, 'credit' => 0];
                }

                LedgerService::post([
                    'type' => 'sale',
                    'date' => $date,
                    'site_id' => $salesOrder->site_id,
                    'narration' => "Sale {$salesOrder->order_no} to {$salesOrder->party->name}",
                    'reference' => $salesOrder,
                    'created_by' => Auth::id(),
                    'lines' => $lines,
                ]);
            }

            $costTotal = round($costTotal, 2);
            if ($costTotal > 0) {
                LedgerService::post([
                    'type' => 'sale',
                    'date' => $date,
                    'site_id' => $salesOrder->site_id,
                    'narration' => "Cost of goods for {$salesOrder->order_no}",
                    'reference' => $salesOrder,
                    'created_by' => Auth::id(),
                    'lines' => [
                        ['account' => 'cost_of_goods_sold', 'debit' => $costTotal, 'credit' => 0],
                        ['account' => 'inventory', 'debit' => 0, 'credit' => $costTotal],
                    ],
                ]);
            }

            $salesOrder->update([
                'status' => 'delivered',
                'delivered_at' => $date,
                'delivered_by' => Auth::id(),
            ]);
        });

        return back()->with('success', "Order {$salesOrder->order_no} delivered — {$salesOrder->party->name} billed ".number_format($salesOrder->total, 2).'.');
    }

    /** Money received for the order after it was taken — part or all of what is due. */
    public function receivePayment(Request $request, SalesOrder $salesOrder)
    {
        if ($salesOrder->status === 'cancelled') {
            return back()->with('error', 'A cancelled order takes no payment.');
        }

        $due = $salesOrder->dueAmount();
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$due],
            'ledger_account_id' => ['required', 'integer'],
            'collection_date' => ['required', 'date'],
        ], [
            'amount.max' => 'Only '.number_format($due, 2).' is due on this order.',
        ]);

        $account = LedgerAccount::where('group', 'cash_bank')->where('status', true)->find($validated['ledger_account_id']);
        if (! $account) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Pick where the money was received (cash or bank).']);
        }

        $collection = DB::transaction(fn () => $this->collect(
            $salesOrder, $salesOrder->party, $account, round((float) $validated['amount'], 2), $validated['collection_date']
        ));

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with('success', "Payment {$collection->collection_no} of ".number_format($collection->amount, 2).' received — '.number_format($salesOrder->dueAmount(), 2).' still due.');
    }

    public function cancel(SalesOrder $salesOrder)
    {
        if ($salesOrder->status !== 'pending') {
            return back()->with('error', 'Only a pending order can be cancelled.');
        }

        $salesOrder->update(['status' => 'cancelled']);

        return back()->with('success', "Order {$salesOrder->order_no} cancelled.");
    }

    /**
     * The order as a cash memo, in one of three designs: 1 follows the
     * shop's printed memo pad, 2 is the gold-seal design, 3 the tailor's
     * tape design.
     */
    public function print(SalesOrder $salesOrder, string $design = '2')
    {
        $salesOrder->load(['party', 'collections', 'items.product', 'items.productVariant.attributeValues', 'items.lot']);

        return view("admin.sales-orders.memos.memo-{$design}", [
            'order' => $salesOrder,
            'company' => \App\Models\CompanySetting::current(),
            'design' => (int) $design,
        ]);
    }
}
