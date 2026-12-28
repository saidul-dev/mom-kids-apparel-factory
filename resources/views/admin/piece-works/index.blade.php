@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Piece Work') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('Piece Work') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Pieces each piece-rate worker did and earned — recorded from the production page.') }}</p>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <div>
            <x-input-label for="from" :value="__('From')" />
            <x-text-input id="from" name="from" type="date" class="mt-1" :value="$from" />
        </div>
        <div>
            <x-input-label for="to" :value="__('To')" />
            <x-text-input id="to" name="to" type="date" class="mt-1" :value="$to" />
        </div>
        <div class="min-w-[200px]">
            <x-input-label for="employee_id" :value="__('Worker')" />
            <select id="employee_id" name="employee_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                <option value="">{{ __('All workers') }}</option>
                @foreach ($employees as $employee)
                <option value="{{ $employee->id }}" @selected($employeeId === $employee->id)>{{ $employee->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Show') }}</button>
        <a href="{{ route('piece-works.index', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}"
           class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('This month') }}</a>
    </form>

    <!-- Per worker -->
    @php
        $canPay = auth()->user()->can('hrm.create') && $accounts->isNotEmpty();
        $payErrors = $errors->hasAny(['employee_id', 'amount', 'ledger_account_id', 'payment_date']);
        $cols = $canPay ? 6 : 5;
        // What the drawer shows for each worker.
        $drawerRows = $byEmployee->mapWithKeys(fn ($r) => [$r['employee']->id => [
            'id' => $r['employee']->id,
            'name' => $r['employee']->name,
            'pcs' => $qty($r['pcs']),
            'earned' => number_format($r['amount'], 2),
            'paid' => number_format($r['paid'], 2),
            'balance' => number_format($r['balance'], 2),
            'suggest' => $r['balance'] > 0 ? $r['balance'] : '',
            'owed' => $r['balance'] > 0,
            'payments' => $r['payments'],
        ]]);
        $reopen = $payErrors ? $drawerRows->get((int) old('employee_id')) : null;
    @endphp
    <div x-data="{ worker: @js($reopen), rows: @js($drawerRows), pay(id) { this.worker = this.rows[id]; } }"
         @keydown.escape.window="worker = null">
    <div class="mb-4 rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
            <h3 class="text-sm font-semibold text-slate-800">{{ __('By worker') }}</h3>
            <p class="text-xs text-slate-500">{{ __('Paid here counts as an advance — the month\'s payroll cuts it from the piece earnings.') }}</p>
        </div>
        @if ($payErrors && ! $reopen)
        <div class="px-5 pt-3"><x-input-error :messages="$errors->get('employee_id')" /></div>
        @endif
        <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm">
            <thead>
                <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-2.5 font-semibold">{{ __('Worker') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Pieces') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Earned') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Paid') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Balance') }}</th>
                    @if ($canPay)<th class="px-5 py-2.5"></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($byEmployee as $row)
                <tr>
                    <td class="px-5 py-2.5 font-semibold text-slate-800">{{ $row['employee']->name }}</td>
                    <td class="px-5 py-2.5 text-right text-slate-700">{{ $qty($row['pcs']) }}</td>
                    <td class="px-5 py-2.5 text-right font-semibold text-slate-800">{{ number_format($row['amount'], 2) }}</td>
                    <td class="px-5 py-2.5 text-right">
                        @if ($row['paid'] > 0)
                        <a href="{{ route('salary-advances.index', ['employee_id' => $row['employee']->id]) }}" class="font-semibold text-emerald-700 hover:underline">{{ number_format($row['paid'], 2) }}</a>
                        @else
                        <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="px-5 py-2.5 text-right font-semibold {{ $row['balance'] > 0 ? 'text-rose-600' : ($row['balance'] < 0 ? 'text-amber-600' : 'text-slate-500') }}">
                        {{ number_format($row['balance'], 2) }}
                    </td>
                    @if ($canPay)
                    <td class="px-5 py-2.5 text-right">
                        <button type="button" @click="pay({{ $row['employee']->id }})"
                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                            {{ __('Pay') }}
                        </button>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="{{ $cols }}" class="px-5 py-8 text-center text-slate-400">{{ __('No piece work in this period.') }}</td></tr>
                @endforelse
            </tbody>
            @if ($byEmployee->isNotEmpty())
            <tfoot>
                <tr class="border-t border-slate-100 bg-slate-50">
                    <td class="px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Total') }}</td>
                    <td class="px-5 py-2.5 text-right font-bold text-slate-800">{{ $qty($byEmployee->sum('pcs')) }}</td>
                    <td class="px-5 py-2.5 text-right font-bold text-slate-800">{{ number_format($byEmployee->sum('amount'), 2) }}</td>
                    <td class="px-5 py-2.5 text-right font-bold text-emerald-700">{{ number_format($byEmployee->sum('paid'), 2) }}</td>
                    <td class="px-5 py-2.5 text-right font-bold text-slate-800">{{ number_format($byEmployee->sum('balance'), 2) }}</td>
                    @if ($canPay)<td></td>@endif
                </tr>
            </tfoot>
            @endif
        </table>
        </div>
    </div>

    @if ($canPay)
    <!-- Pay drawer -->
    <div x-show="worker" x-cloak class="fixed inset-0 z-50">
        <div class="absolute inset-0 bg-slate-900/40" @click="worker = null" x-show="worker" x-transition.opacity></div>
        <aside class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-slate-50 shadow-2xl"
               x-show="worker"
               x-transition:enter="transform transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transform transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
            <template x-if="worker">
            <form method="POST" action="{{ route('piece-works.payments.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="employee_id" :value="worker.id">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <div class="min-w-0">
                        <h3 class="font-bold text-brand-900">{{ __('Pay') }} · <span x-text="worker.name"></span></h3>
                        <p class="text-xs text-slate-500">{{ \Carbon\Carbon::parse($from)->format('d M') }} – {{ \Carbon\Carbon::parse($to)->format('d M, Y') }}</p>
                    </div>
                    <button type="button" @click="worker = null" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Close') }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-4">
                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ __('Earned') }}</p>
                            <p class="mt-1 font-bold text-slate-800" x-text="worker.earned"></p>
                            <p class="text-[11px] text-slate-400"><span x-text="worker.pcs"></span> {{ __('pcs') }}</p>
                        </div>
                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ __('Paid') }}</p>
                            <p class="mt-1 font-bold text-emerald-700" x-text="worker.paid"></p>
                        </div>
                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ __('Balance') }}</p>
                            <p class="mt-1 font-bold" :class="worker.owed ? 'text-rose-600' : 'text-slate-500'" x-text="worker.balance"></p>
                        </div>
                    </div>

                    <div class="space-y-3 rounded-xl bg-white p-4 ring-1 ring-slate-200">
                        <div>
                            <x-input-label for="pay_amount" :value="__('Amount')" />
                            <input id="pay_amount" name="amount" type="number" step="0.01" min="1" required
                                   value="{{ $reopen ? old('amount') : '' }}" x-init="if (! $el.value) $el.value = worker.suggest"
                                   class="mt-1 block w-full rounded-lg border-slate-300 text-right text-lg font-bold focus:border-accent-500 focus:ring-accent-500">
                            <x-input-error :messages="$errors->get('amount')" />
                        </div>
                        <div>
                            <x-input-label for="pay_account" :value="__('Paid from')" />
                            <select id="pay_account" name="ledger_account_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                                @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected($reopen && (int) old('ledger_account_id') === $account->id)>{{ $account->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('ledger_account_id')" />
                        </div>
                        <div>
                            <x-input-label for="pay_date" :value="__('Date')" />
                            <input id="pay_date" name="payment_date" type="date" required value="{{ $reopen ? old('payment_date') : now()->toDateString() }}"
                                   class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                            <x-input-error :messages="$errors->get('payment_date')" />
                        </div>
                        <div>
                            <x-input-label for="pay_note" :value="__('Note (optional)')" />
                            <input id="pay_note" name="note" type="text" maxlength="1000" value="{{ $reopen ? old('note') : '' }}"
                                   class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                        </div>
                        <x-input-error :messages="$errors->get('employee_id')" />
                        <p class="text-xs text-slate-500">{{ __('Paid here counts as an advance — the month\'s payroll cuts it from the piece earnings.') }}</p>
                    </div>

                    <div class="rounded-xl bg-white ring-1 ring-slate-200" x-show="worker.payments.length">
                        <p class="border-b border-slate-100 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Paid in these dates') }}</p>
                        <template x-for="p in worker.payments" :key="p.no">
                            <a :href="p.url" class="flex items-center justify-between border-b border-slate-50 px-4 py-2 text-sm last:border-0 hover:bg-slate-50">
                                <span><span class="font-mono text-xs font-semibold text-accent-700" x-text="p.no"></span> <span class="text-xs text-slate-500" x-text="p.date"></span></span>
                                <span class="font-semibold text-emerald-700" x-text="p.amount"></span>
                            </a>
                        </template>
                    </div>
                </div>

                <div class="flex gap-2 border-t border-slate-200 bg-white p-4">
                    <button type="submit" class="flex-1 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">{{ __('Save Payment') }}</button>
                    <button type="button" @click="worker = null" class="rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Cancel') }}</button>
                </div>
            </form>
            </template>
        </aside>
    </div>
    @endif
    </div>

    <!-- Every entry -->
    @if ($works->isNotEmpty())
    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-3">
            <h3 class="text-sm font-semibold text-slate-800">{{ __('Entries') }}</h3>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-sm">
            <thead>
                <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-2.5 font-semibold">{{ __('Date') }}</th>
                    <th class="px-5 py-2.5 font-semibold">{{ __('Worker') }}</th>
                    <th class="px-5 py-2.5 font-semibold">{{ __('Production') }}</th>
                    <th class="px-5 py-2.5 font-semibold">{{ __('Stage') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Pieces') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Rate') }}</th>
                    <th class="px-5 py-2.5 font-semibold text-right">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($works as $work)
                <tr>
                    <td class="px-5 py-2.5 text-slate-600">{{ $work->entry_date->format('d M, Y') }}</td>
                    <td class="px-5 py-2.5 font-semibold text-slate-800">{{ $work->employee->name }}</td>
                    <td class="px-5 py-2.5">
                        <a href="{{ route('production-orders.show', $work->productionOrder) }}" class="font-mono text-xs font-semibold text-accent-700 hover:underline">{{ $work->productionOrder->production_no }}</a>
                        <span class="block text-xs text-slate-500">{{ $work->productionOrder->item_label }}</span>
                    </td>
                    <td class="px-5 py-2.5 text-slate-600">{{ __($work->stage_label) }}</td>
                    <td class="px-5 py-2.5 text-right text-slate-800">{{ $qty($work->quantity) }}</td>
                    <td class="px-5 py-2.5 text-right text-slate-600">{{ number_format($work->rate, 2) }}</td>
                    <td class="px-5 py-2.5 text-right font-semibold text-slate-800">{{ number_format($work->amount, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
    @endif
</x-app-layout>
