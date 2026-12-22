<x-app-layout>
    <x-slot name="title">{{ __('Salary Advances') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Salary Advances') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Money paid ahead of salary — cut from the next salaries in monthly installments.') }}</p>
            </div>
            @can('hrm.create')
            <a href="{{ route('salary-advances.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('Give Advance') }}
            </a>
            @endcan
        </div>
    </x-slot>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-[auto_1fr] sm:items-center">
        <div class="rounded-2xl bg-white px-5 py-3 shadow-sm ring-1 ring-slate-200">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ __('Still owed by employees') }}</p>
            <p class="font-mono text-2xl font-black tabular-nums text-amber-700">{{ number_format($outstanding, 2) }}</p>
        </div>

        <form method="GET" class="flex flex-wrap items-center justify-end gap-2">
            <div class="inline-flex rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200">
                @foreach (['' => __('All'), 'open' => __('Still owed'), 'settled' => __('Paid back')] as $key => $label)
                <a href="{{ route('salary-advances.index', array_filter(['status' => $key, 'employee_id' => request('employee_id')])) }}"
                   class="rounded-lg px-4 py-1.5 text-sm font-semibold transition {{ ($status ?? '') === $key ? 'bg-brand-800 text-white' : 'text-slate-600 hover:bg-slate-50' }}">{{ $label }}</a>
                @endforeach
            </div>
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <select name="employee_id" onchange="this.form.submit()"
                    class="rounded-lg border-slate-200 bg-white text-sm focus:border-accent-500 focus:ring-accent-500">
                <option value="">{{ __('All employees') }}</option>
                @foreach ($employees as $employee)
                <option value="{{ $employee->id }}" @selected((string) request('employee_id') === (string) $employee->id)>{{ $employee->name }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[860px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-3 font-semibold">{{ __('Advance') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Employee') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Amount') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Monthly Cut') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Cut From') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Paid Back') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Still Owed') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($advances as $advance)
                @php
                    $recovered = $advance->recovered();
                    $balance = $advance->balance();
                    $pct = $advance->amount > 0 ? min(100, round($recovered / (float) $advance->amount * 100)) : 0;
                @endphp
                <tr class="hover:bg-slate-50 cursor-pointer" onclick="window.location='{{ route('salary-advances.show', $advance) }}'">
                    <td class="px-5 py-3">
                        <a href="{{ route('salary-advances.show', $advance) }}" class="font-mono font-semibold text-brand-800 hover:underline">{{ $advance->advance_no }}</a>
                        <span class="block text-xs text-slate-400">{{ $advance->advance_date->format('d M Y') }}</span>
                    </td>
                    <td class="px-5 py-3 font-semibold text-slate-800">{{ $advance->employee->name }}</td>
                    <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ number_format($advance->amount, 2) }}</td>
                    <td class="px-5 py-3 text-right tabular-nums text-slate-600">{{ $advance->installment ? number_format($advance->installment, 2) : __('All at once') }}</td>
                    <td class="px-5 py-3 text-slate-600">{{ $advance->startLabel() }}</td>
                    <td class="px-5 py-3">
                        <div class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full {{ $balance <= 0 ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $pct }}%"></div>
                        </div>
                        <span class="mt-1 block text-xs text-slate-500">{{ number_format($recovered, 2) }}</span>
                    </td>
                    <td class="px-5 py-3 text-right">
                        @if ($balance <= 0)
                        <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ __('Paid back') }}</span>
                        @else
                        <span class="font-semibold tabular-nums text-amber-700">{{ number_format($balance, 2) }}</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="px-5 py-10 text-center text-slate-400">{{ __('No salary advances yet.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        @if ($advances->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">{{ $advances->links() }}</div>
        @endif
    </div>
</x-app-layout>
