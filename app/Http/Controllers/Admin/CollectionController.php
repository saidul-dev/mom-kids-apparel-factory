<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\CompanySetting;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Project;
use App\Models\SalesOrder;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment In — settles the Accounts Receivable a Sale (or a Customer's
 * opening balance) created. Symmetric counterpart to PaymentController
 * (Payment Out). See docs/accounting-foundation.md.
 */
class CollectionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounts.view', only: ['index', 'show', 'print']),
            new Middleware('permission:accounts.create', only: ['create', 'store']),
        ];
    }

    public function index(Request $request)
    {
        $partyId = $request->filled('party_id') ? $request->integer('party_id') : null;

        $collections = Collection::with(['party', 'account'])
            ->when($partyId, fn ($q) => $q->where('party_id', $partyId))
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $customers = Party::where('is_customer', true)->where('status', true)->orderBy('name')->get(['id', 'name']);

        return view('admin.collections.index', compact('collections', 'customers', 'partyId'));
    }

    /**
     * Picking a Customer reveals their current receivable balance so the
     * amount can be judged against it — not enforced as a hard cap, since
     * collecting more than currently due is a valid advance-from-customer
     * case (the signed balance math already handles that correctly).
     */
    public function create(Request $request)
    {
        $customers = Party::where('is_customer', true)->where('status', true)->orderBy('name')->get(['id', 'name']);
        $accounts = LedgerAccount::where('group', 'cash_bank')->where('status', true)->orderBy('name')->get(['id', 'name']);

        $party = $request->filled('party_id') ? Party::findOrFail($request->integer('party_id')) : null;
        $receivable = $party?->receivableBalance();

        // The customer's open orders with something still due, so the money
        // can be put against one and show on that order's paid / due.
        $orders = $party
            ? SalesOrder::where('party_id', $party->id)->where('status', '!=', 'cancelled')->orderByDesc('order_date')->get()
                ->map(fn (SalesOrder $o) => (object) ['id' => $o->id, 'order_no' => $o->order_no, 'date' => $o->order_date, 'due' => $o->dueAmount()])
                ->filter(fn ($o) => $o->due > 0)->values()
            : collect();

        return view('admin.collections.create', compact('customers', 'accounts', 'party', 'receivable', 'orders'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'sales_order_id' => ['nullable', 'integer'],
            'ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            // Part of the due let go — charged to Discount Allowed.
            'waiver' => ['nullable', 'numeric', 'min:0'],
            'collection_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $party = Party::findOrFail($validated['party_id']);
        if (! $party->is_customer) {
            throw ValidationException::withMessages(['party_id' => 'Pick a party marked as a Customer.']);
        }

        $project = null;
        if (! empty($validated['project_id'])) {
            $project = Project::findOrFail($validated['project_id']);
            if ($project->party_id !== $party->id) {
                throw ValidationException::withMessages(['project_id' => 'This project does not belong to the selected party.']);
            }
        }

        $order = null;
        if (! empty($validated['sales_order_id'])) {
            $order = SalesOrder::where('party_id', $party->id)->where('status', '!=', 'cancelled')->find($validated['sales_order_id']);
            if (! $order) {
                throw ValidationException::withMessages(['sales_order_id' => 'That order is not an open order of this customer.']);
            }
        }

        $account = LedgerAccount::where('group', 'cash_bank')->findOrFail($validated['ledger_account_id']);

        $amount = round((float) $validated['amount'], 2);
        $waiver = round((float) ($validated['waiver'] ?? 0), 2);
        if ($amount + $waiver <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
        }
        if ($waiver > 0) {
            // Only what is still due after this payment can be let go.
            $waivable = max(round($party->receivableBalance() - $amount, 2), 0);
            if ($waiver - $waivable > 0.004) {
                throw ValidationException::withMessages([
                    'waiver' => 'Only '.number_format($waivable, 2).' is left due after this payment — the waiver can\'t be more.',
                ]);
            }
        }

        $collection = DB::transaction(function () use ($validated, $party, $project, $order, $account, $amount, $waiver) {
            $collection = Collection::create([
                'collection_no' => 'PENDING',
                'party_id' => $party->id,
                'project_id' => $project?->id,
                'sales_order_id' => $order?->id,
                'ledger_account_id' => $account->id,
                'amount' => $amount,
                'waiver' => $waiver,
                'collection_date' => $validated['collection_date'],
                'reference_no' => $validated['reference_no'] ?? null,
                'note' => $validated['note'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $collection->update(['collection_no' => 'COL-'.str_pad($collection->id, 6, '0', STR_PAD_LEFT)]);

            LedgerService::post([
                'type' => 'payment_in',
                'date' => $validated['collection_date'],
                // The receiving account's own site wins when it's tied to
                // one (e.g. "Warehouse A Cash"); a company-wide account
                // (site_id null) falls back to the linked project's site,
                // so Day Book still shows something meaningful instead of
                // a blank dash.
                'site_id' => $account->site_id ?? $project?->site_id,
                'narration' => "Collection from {$party->name} ({$collection->collection_no})"
                    .($waiver > 0 ? ', '.number_format($waiver, 2).' waived' : ''),
                'reference' => $collection,
                'created_by' => Auth::id(),
                'lines' => array_values(array_filter([
                    $amount > 0 ? ['account' => $account, 'debit' => $amount] : null,
                    $waiver > 0 ? ['account' => 'discount_allowed', 'debit' => $waiver] : null,
                    ['account' => 'accounts_receivable', 'party_id' => $party->id, 'credit' => round($amount + $waiver, 2)],
                ])),
            ]);

            return $collection;
        });

        return $project
            ? redirect()->route('projects.show', $project)->with('success', "Collection {$collection->collection_no} recorded.")
            : redirect()->route('collections.show', $collection)->with('success', "Collection {$collection->collection_no} recorded.");
    }

    public function show(Collection $collection)
    {
        $collection->load(['party', 'account', 'creator', 'ledgerTransaction.lines.account']);

        return view('admin.collections.show', compact('collection'));
    }

    public function print(Collection $collection)
    {
        $collection->load(['party', 'account', 'creator']);
        $company = CompanySetting::current();

        return view('admin.collections.print', compact('collection', 'company'));
    }
}
