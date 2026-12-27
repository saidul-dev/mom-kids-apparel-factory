<x-app-layout>
    <x-slot name="title">{{ $purchase->purchase_no }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ $purchase->purchase_no }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Purchase detail') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="rounded-xl bg-white px-4 py-2 text-right shadow-sm ring-1 ring-slate-200">
                    <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Supplier due (all purchases)') }}</span>
                    @if ($supplierDue > 0.004)
                    <span class="block text-lg font-bold text-rose-600">{{ number_format($supplierDue, 2) }}</span>
                    @else
                    <span class="block text-lg font-bold text-emerald-600">{{ __('Paid up') }}</span>
                    @endif
                </div>
            </div>
        </div>
    </x-slot>

    @php
        $payStatus = $purchase->paymentStatus();
    @endphp
    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 p-6 mb-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="grid flex-1 grid-cols-1 sm:grid-cols-4 gap-4 text-sm">
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Supplier') }}</span>
                <span class="block font-semibold text-slate-800">{{ $purchase->party->name }}</span>
            </div>
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Received at') }}</span>
                <span class="block text-slate-700">{{ $purchase->site->name }}</span>
            </div>
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Date') }}</span>
                <span class="block text-slate-700">{{ $purchase->purchase_date->format('d M, Y') }} {{ __('by') }} {{ $purchase->createdBy->name ?? '—' }}</span>
            </div>
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Voucher') }}</span>
                <span class="block text-slate-700">{{ $purchase->ledgerTransaction->voucher_no ?? '—' }}</span>
            </div>
            @if ($purchase->supplier_invoice_no)
            <div>
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Supplier Invoice') }}</span>
                <span class="block text-slate-700">{{ $purchase->supplier_invoice_no }}</span>
            </div>
            @endif
            @if ($purchase->note)
            <div class="sm:col-span-3">
                <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ __('Note') }}</span>
                <span class="block text-slate-700">{{ $purchase->note }}</span>
            </div>
            @endif
        </div>
        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ ['paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'partial' => 'bg-amber-50 text-amber-700 ring-amber-200', 'due' => 'bg-rose-50 text-rose-600 ring-rose-200'][$payStatus] }}">
            {{ ['paid' => __('Paid'), 'partial' => __('Partially paid'), 'due' => __('Not paid')][$payStatus] }}
        </span>
        </div>

        {{-- Unpaid on this purchase and still owed overall: pay it right here. --}}
        @if ($purchase->dueAmount() > 0 && $supplierDue > 0.004)
        @can('inventory.create')
        <div class="mt-5 border-t border-slate-100 pt-5">
            <x-settle-form :action="route('purchases.payments.store', $purchase)" :due="$purchase->dueAmount()" :accounts="$accounts"
                           date-name="payment_date" :button-label="__('Pay Supplier')" :account-label="__('Paid from')" />
        </div>
        @endcan
        @endif
    </div>

    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[700px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-3 font-semibold">{{ __('Item') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Unit') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Quantity') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Unit Cost') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Line Total') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($purchase->items as $item)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3">
                        <span class="block font-semibold text-slate-800">
                            {{ $item->product->name }}{{ $item->productVariant ? ' — '.$item->productVariant->label : '' }}
                        </span>
                        <span class="block text-xs text-slate-400">{{ $item->productVariant->sku ?? $item->product->sku }}</span>
                    </td>
                    <td class="px-5 py-3 text-slate-600">{{ $item->product->stockUnit?->short_name ?? '—' }}</td>
                    <td class="px-5 py-3 text-right font-semibold text-slate-800">{{ rtrim(rtrim(number_format($item->quantity, 4), '0'), '.') ?: '0' }}</td>
                    <td class="px-5 py-3 text-right text-slate-600">{{ number_format($item->unit_cost, 2) }}</td>
                    <td class="px-5 py-3 text-right text-slate-800">{{ number_format($item->line_total, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-slate-200 text-sm">
                <tr>
                    <td colspan="4" class="px-5 py-2 text-right text-slate-500">{{ __('Subtotal') }}</td>
                    <td class="px-5 py-2 text-right text-slate-800">{{ number_format($purchase->subtotal, 2) }}</td>
                </tr>
                @if ((float) $purchase->discount > 0)
                <tr>
                    <td colspan="4" class="px-5 py-2 text-right text-slate-500">{{ __('Discount') }}</td>
                    <td class="px-5 py-2 text-right text-slate-800">− {{ number_format($purchase->discount, 2) }}</td>
                </tr>
                @endif
                <tr>
                    <td colspan="4" class="px-5 py-3 text-right font-semibold text-slate-700">{{ __('Total') }}</td>
                    <td class="px-5 py-3 text-right text-base font-bold text-brand-900">{{ number_format($purchase->total, 2) }}</td>
                </tr>
                @if ($purchase->payments->isNotEmpty())
                <tr>
                    <td colspan="4" class="px-5 py-2 text-right text-slate-500">
                        {{ __('Paid') }}
                        <span class="text-xs text-slate-400">
                            (@foreach ($purchase->payments as $p)@can('accounts.view')<a href="{{ route('payments.show', $p) }}" class="font-mono text-accent-700 hover:underline">{{ $p->payment_no }}</a>@else<span class="font-mono">{{ $p->payment_no }}</span>@endcan{{ $loop->last ? '' : ', ' }}@endforeach)
                        </span>
                    </td>
                    <td class="px-5 py-2 text-right font-semibold text-emerald-700">{{ number_format($purchase->paidAmount(), 2) }}</td>
                </tr>
                <tr>
                    <td colspan="4" class="px-5 py-2 text-right font-semibold text-slate-700">{{ __('Due') }}</td>
                    <td class="px-5 py-2 text-right font-bold {{ $purchase->dueAmount() > 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ number_format($purchase->dueAmount(), 2) }}</td>
                </tr>
                @endif
            </tfoot>
        </table>
        </div>
    </div>
</x-app-layout>
