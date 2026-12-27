<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ResolvesStockItems;
use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Models\Lot;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Purchase;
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
 * Purchase from a Supplier — fabric rolls, thread, poly bags, etc. land
 * in stock at the receiving Site (usually the Factory) so Production can
 * consume them. See docs/garments-production.md.
 */
class PurchaseController extends Controller implements HasMiddleware
{
    use ResolvesStockItems;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:inventory.view', only: ['index', 'show']),
            // Paying for a purchase is part of buying, like paying with it.
            new Middleware('permission:inventory.create', only: ['create', 'store', 'pay']),
        ];
    }

    public function index(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $suppliers = Party::where('is_supplier', true)->orderBy('name')->get(['id', 'name']);
        $siteId = $this->dutySiteId($request);
        $partyId = $request->filled('party_id') ? $request->integer('party_id') : null;

        $purchases = Purchase::with(['site', 'party', 'createdBy'])
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->when($partyId, fn ($q) => $q->where('party_id', $partyId))
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.purchases.index', compact('purchases', 'sites', 'suppliers', 'siteId', 'partyId'));
    }

    public function create(Request $request)
    {
        $sites = Site::where('status', true)->orderBy('name')->get();
        $suppliers = Party::where('is_supplier', true)->where('status', true)->orderBy('name')->get(['id', 'name']);
        $site = Site::find($this->dutySiteId($request));

        $itemOptions = $site ? $this->stockItemOptions($site->id) : collect();

        $accounts = $this->cashAccounts();

        return view('admin.purchases.create', compact('sites', 'suppliers', 'site', 'itemOptions', 'accounts'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'purchase_date' => ['required', 'date'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:100'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item' => ['required', 'string', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            // Money paid with the purchase: nothing, part of it, or all of it.
            'payment_status' => ['nullable', Rule::in(['due', 'partial', 'paid'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'ledger_account_id' => ['nullable', 'integer'],
        ]);

        $party = Party::findOrFail($validated['party_id']);
        if (! $party->is_supplier) {
            throw ValidationException::withMessages(['party_id' => 'Pick a party marked as a Supplier.']);
        }

        $rows = [];
        foreach ($validated['items'] as $i => $row) {
            [$product, $variant] = $this->resolveItem($row['item']);

            if (! $product) {
                throw ValidationException::withMessages(["items.{$i}.item" => 'Pick a valid product or variant.']);
            }

            $rows[] = [
                'product' => $product,
                'variant' => $variant,
                'quantity' => (float) $row['quantity'],
                'unit_cost' => (float) $row['unit_cost'],
                'line_total' => round((float) $row['quantity'] * (float) $row['unit_cost'], 2),
            ];
        }

        $subtotal = round(array_sum(array_column($rows, 'line_total')), 2);
        $discount = round((float) ($validated['discount'] ?? 0), 2);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the subtotal.']);
        }

        $total = round($subtotal - $discount, 2);
        // Spread the header discount across lines pro-rata so each item's
        // stocked cost reflects what was actually paid for it.
        $costFactor = $subtotal > 0 ? $total / $subtotal : 0;
        [$paid, $account] = $this->paymentMade($validated, $total);

        $purchase = DB::transaction(function () use ($validated, $rows, $subtotal, $discount, $total, $costFactor, $party, $paid, $account) {
            $purchase = Purchase::create([
                'purchase_no' => 'PENDING',
                'site_id' => $validated['site_id'],
                'party_id' => $party->id,
                'purchase_date' => $validated['purchase_date'],
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'note' => $validated['note'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $purchase->update(['purchase_no' => 'PUR-'.str_pad($purchase->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($rows as $row) {
                // A bought garment is a lot of its own, numbered like a
                // production of that item; its price is set on the lot later.
                $lot = null;
                if ($row['product']->type === 'finished_good') {
                    $baseNo = Lot::nextBaseNo($row['product']);
                    $lot = Lot::create([
                        'lot_no' => Lot::numberFor($baseNo, $row['variant']),
                        'base_no' => $baseNo,
                        'product_id' => $row['product']->id,
                        'product_variant_id' => $row['variant']?->id,
                        'source' => 'purchase',
                        'unit_cost' => round($row['unit_cost'] * $costFactor, 4),
                    ]);
                }

                $purchase->items()->create([
                    'product_id' => $row['product']->id,
                    'product_variant_id' => $row['variant']?->id,
                    'quantity' => $row['quantity'],
                    'unit_cost' => $row['unit_cost'],
                    'line_total' => $row['line_total'],
                ]);

                StockMovement::create([
                    'product_id' => $row['product']->id,
                    'product_variant_id' => $row['variant']?->id,
                    'lot_id' => $lot?->id,
                    'site_id' => $validated['site_id'],
                    'type' => 'purchase',
                    'quantity' => $row['quantity'],
                    'unit_cost' => round($row['unit_cost'] * $costFactor, 4),
                    'moved_at' => $validated['purchase_date'],
                    'created_by' => Auth::id(),
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                ]);
            }

            if ($total > 0) {
                LedgerService::post([
                    'type' => 'purchase',
                    'date' => $validated['purchase_date'],
                    'site_id' => $validated['site_id'],
                    'narration' => "Purchase {$purchase->purchase_no} from {$party->name}",
                    'reference' => $purchase,
                    'created_by' => Auth::id(),
                    'lines' => [
                        ['account' => 'inventory', 'debit' => $total, 'credit' => 0],
                        ['account' => 'accounts_payable', 'party_id' => $party->id, 'debit' => 0, 'credit' => $total],
                    ],
                ]);
            }

            if ($paid > 0) {
                $this->payFor($purchase, $account, $paid, $validated['purchase_date']);
            }

            return $purchase;
        });

        return redirect()->route('purchases.show', $purchase)
            ->with('success', "Purchase {$purchase->purchase_no} recorded — ".count($rows).' item(s) received.');
    }

    public function show(Purchase $purchase)
    {
        $purchase->load([
            'site', 'party', 'createdBy', 'ledgerTransaction', 'payments',
            'items.product.stockUnit', 'items.productVariant.attributeValues',
        ]);

        // What the supplier is owed in all (payments settle the running
        // balance, not one purchase); the Pay button suggests this purchase's
        // total, or less when part of it is already paid.
        $supplierDue = $purchase->party->payableBalance();
        $suggestedPay = round(min((float) $purchase->total, $supplierDue), 2);

        $accounts = $this->cashAccounts();

        return view('admin.purchases.show', compact('purchase', 'supplierDue', 'suggestedPay', 'accounts'));
    }

    /** Money paid to the supplier for this purchase after it was entered. */
    public function pay(Request $request, Purchase $purchase)
    {
        $due = $purchase->dueAmount();
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$due],
            'ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date'],
        ], [
            'amount.max' => 'Only '.number_format($due, 2).' is due on this purchase.',
        ]);

        $account = $this->cashAccounts()->firstWhere('id', (int) $validated['ledger_account_id']);
        if (! $account) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Pick where the money was paid from (cash or bank).']);
        }

        $payment = DB::transaction(fn () => $this->payFor(
            $purchase, $account, round((float) $validated['amount'], 2), $validated['payment_date']
        ));

        return redirect()->route('purchases.show', $purchase)
            ->with('success', "Payment {$payment->payment_no} of ".number_format($payment->amount, 2).' made — '.number_format($purchase->dueAmount(), 2).' still due.');
    }

    /** Cash and bank accounts, Cash in Hand first. */
    protected function cashAccounts()
    {
        return LedgerAccount::where('group', 'cash_bank')->where('status', true)
            ->orderByRaw("code = 'cash_in_hand' desc")->orderBy('name')->get(['id', 'name', 'site_id']);
    }

    /**
     * What was paid with the purchase and from which cash/bank account.
     *
     * @return array{0: float, 1: ?LedgerAccount}
     */
    protected function paymentMade(array $validated, float $total): array
    {
        $status = $validated['payment_status'] ?? 'due';
        if ($status === 'due' || $total <= 0) {
            return [0.0, null];
        }

        $paid = $status === 'paid' ? $total : round((float) ($validated['paid_amount'] ?? 0), 2);
        if ($status === 'partial' && ($paid <= 0 || $paid >= $total)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'A part payment is more than 0 and less than the purchase total ('.number_format($total, 2).').',
            ]);
        }

        $account = $this->cashAccounts()->firstWhere('id', (int) ($validated['ledger_account_id'] ?? 0));
        if (! $account) {
            throw ValidationException::withMessages(['ledger_account_id' => 'Pick where the money was paid from (cash or bank).']);
        }

        return [$paid, $account];
    }

    /** Pay the supplier against this purchase: Debit Payable / Credit Cash or Bank. */
    protected function payFor(Purchase $purchase, LedgerAccount $account, float $amount, string $date): Payment
    {
        $party = $purchase->party;
        $payment = Payment::create([
            'payment_no' => 'PENDING',
            'party_id' => $party->id,
            'purchase_id' => $purchase->id,
            'ledger_account_id' => $account->id,
            'amount' => $amount,
            'payment_date' => $date,
            'note' => "For purchase {$purchase->purchase_no}",
            'created_by' => Auth::id(),
        ]);
        $payment->update(['payment_no' => 'PMT-'.str_pad($payment->id, 6, '0', STR_PAD_LEFT)]);

        LedgerService::post([
            'type' => 'payment_out',
            'date' => $date,
            'site_id' => $account->site_id ?? $purchase->site_id,
            'narration' => "Payment to {$party->name} ({$payment->payment_no}) for purchase {$purchase->purchase_no}",
            'reference' => $payment,
            'created_by' => Auth::id(),
            'lines' => [
                ['account' => 'accounts_payable', 'party_id' => $party->id, 'debit' => $amount],
                ['account' => $account, 'credit' => $amount],
            ],
        ]);

        return $payment;
    }
}
