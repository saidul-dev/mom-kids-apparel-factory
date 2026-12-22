@php
    $recovered = $advance->recovered();
    $balance = $advance->balance();
    $pct = $advance->amount > 0 ? min(100, round($recovered / (float) $advance->amount * 100)) : 0;
@endphp
<x-app-layout>
    <x-slot name="title">{{ $advance->advance_no }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Salary Advance') }} {{ $advance->advance_no }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ $advance->employee->name }} · {{ $advance->advance_date->format('d M Y') }}</p>
            </div>
            <a href="{{ route('salary-advances.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Back') }}</a>
        </div>
    </x-slot>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:col-span-1">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ __('Still Owed') }}</p>
            <p class="mt-1 font-mono text-3xl font-black tabular-nums {{ $balance > 0 ? 'text-amber-700' : 'text-emerald-600' }}">{{ number_format($balance, 2) }}</p>
            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full {{ $balance > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}" style="width: {{ $pct }}%"></div>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($recovered, 2) }} {{ __('of') }} {{ number_format($advance->amount, 2) }} {{ __('paid back') }}</p>

            <dl class="mt-5 divide-y divide-slate-100 text-sm">
                <div class="flex justify-between py-2"><dt class="text-slate-500">{{ __('Cut per salary') }}</dt><dd class="font-semibold text-slate-800">{{ $advance->installment ? number_format($advance->installment, 2) : __('All at once') }}</dd></div>
                <div class="flex justify-between py-2"><dt class="text-slate-500">{{ __('Cut from') }}</dt><dd class="font-semibold text-slate-800">{{ $advance->startLabel() }}</dd></div>
                <div class="flex justify-between py-2"><dt class="text-slate-500">{{ __('Paid from') }}</dt><dd class="font-semibold text-slate-800">{{ $advance->paidFromAccount?->name ?? '—' }}</dd></div>
                @if ($advance->ledgerTransaction)
                <div class="flex justify-between py-2"><dt class="text-slate-500">{{ __('Voucher') }}</dt><dd class="font-mono font-semibold text-slate-800">{{ $advance->ledgerTransaction->voucher_no }}</dd></div>
                @endif
                <div class="flex justify-between py-2"><dt class="text-slate-500">{{ __('Given by') }}</dt><dd class="font-semibold text-slate-800">{{ $advance->creator?->name ?? '—' }}</dd></div>
            </dl>
            @if ($advance->note)
            <p class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">{{ $advance->note }}</p>
            @endif
        </div>

        <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 lg:col-span-2 overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-bold text-brand-900">{{ __('Cut From Salaries') }}</h3>
                <p class="text-xs text-slate-400">{{ __('Each approved payroll run that took part of this advance back.') }}</p>
            </div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-slate-100">
                    @forelse ($advance->recoveries as $recovery)
                    <tr>
                        <td class="px-5 py-3 font-semibold text-slate-800">{{ $recovery->payrollRunItem->payrollRun->monthLabel() }}</td>
                        <td class="px-5 py-3 text-right">
                            <a href="{{ route('payroll-runs.items.payslip', $recovery->payrollRunItem) }}" target="_blank" class="text-xs font-semibold text-accent-700 hover:underline">{{ __('Payslip') }}</a>
                        </td>
                        <td class="px-5 py-3 text-right font-semibold tabular-nums text-slate-800">{{ number_format($recovery->amount, 2) }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td class="px-5 py-10 text-center text-slate-400">
                            {{ __('Nothing cut yet — it starts with the :month payroll.', ['month' => $advance->startLabel()]) }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
