<x-app-layout>
    <x-slot name="title">{{ __('Give Salary Advance') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('Give Salary Advance') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Paid out now, then cut from the salaries that follow.') }}</p>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('salary-advances.store') }}"
          x-data="{
              employee: @js((string) old('employee_id', request('employee_id', ''))),
              owed: @js($owed),
              amount: @js(old('amount', '')),
              installment: @js(old('installment', '')),
              start: @js(old('start_month', now()->format('Y-m'))),
              get months() {
                  const a = parseFloat(this.amount) || 0, i = parseFloat(this.installment) || 0;
                  return a > 0 ? (i > 0 ? Math.ceil(a / i) : 1) : 0;
              },
              get lastMonth() {
                  if (!this.start || this.months < 1) return '';
                  const [y, m] = this.start.split('-').map(Number);
                  const d = new Date(y, m - 1 + this.months - 1, 1);
                  return d.toLocaleString('en', { month: 'long', year: 'numeric' });
              },
              money(v) { return (parseFloat(v) || 0).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
          }">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6 items-start">
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 space-y-5">
                <div>
                    <x-input-label for="employee_id" :value="__('Employee')" />
                    <select id="employee_id" name="employee_id" x-model="employee" required
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                        <option value="">{{ __('Select employee…') }}</option>
                        @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                        @endforeach
                    </select>
                    <p x-show="employee && owed[employee] > 0" x-cloak class="mt-1.5 text-xs text-amber-700">
                        {{ __('Already owes') }} <b x-text="money(owed[employee])"></b> {{ __('from earlier advances — this is added on top.') }}
                    </p>
                    <x-input-error class="mt-2" :messages="$errors->get('employee_id')" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="amount" :value="__('Advance Amount')" />
                        <x-text-input id="amount" name="amount" type="number" step="0.01" min="1" class="mt-1 block w-full text-lg font-bold" x-model="amount" required />
                        <x-input-error class="mt-2" :messages="$errors->get('amount')" />
                    </div>
                    <div>
                        <x-input-label for="advance_date" :value="__('Date Given')" />
                        <x-text-input id="advance_date" name="advance_date" type="date" class="mt-1 block w-full" :value="old('advance_date', now()->toDateString())" required />
                        <x-input-error class="mt-2" :messages="$errors->get('advance_date')" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="installment" :value="__('Cut Per Month')" />
                        <x-text-input id="installment" name="installment" type="number" step="0.01" min="1" class="mt-1 block w-full" x-model="installment"
                                      placeholder="{{ __('Blank = all from one salary') }}" />
                        <x-input-error class="mt-2" :messages="$errors->get('installment')" />
                    </div>
                    <div>
                        <x-input-label for="start_month" :value="__('Start Cutting From (salary of)')" />
                        <x-text-input id="start_month" name="start_month" type="month" class="mt-1 block w-full" x-model="start" required />
                        <x-input-error class="mt-2" :messages="$errors->get('start_month')" />
                    </div>
                </div>

                <div>
                    <x-input-label for="paid_from_account_id" :value="__('Paid From')" />
                    <select id="paid_from_account_id" name="paid_from_account_id" required
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                        <option value="">{{ __('Select a cash/bank account…') }}</option>
                        @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected((string) old('paid_from_account_id', $accounts->count() === 1 ? $account->id : '') === (string) $account->id)>{{ $account->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('paid_from_account_id')" />
                </div>

                <div>
                    <x-input-label for="note" :value="__('Note (optional)')" />
                    <textarea id="note" name="note" rows="2" placeholder="{{ __('Why it was taken…') }}"
                              class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">{{ old('note') }}</textarea>
                </div>

                <button type="submit" class="w-full rounded-lg bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 lg:hidden">{{ __('Give Advance') }}</button>
            </div>

            <div class="lg:sticky lg:top-6 rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
                <div class="bg-gradient-to-br from-brand-900 to-brand-700 p-5 text-white">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-brand-200">{{ $nextNo }}</p>
                    <p class="mt-1 font-mono text-3xl font-black tabular-nums" x-text="money(amount)"></p>
                    <p class="text-xs text-brand-200">{{ __('paid out today') }}</p>
                </div>
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between px-5 py-3">
                        <dt class="text-slate-500">{{ __('Cut per salary') }}</dt>
                        <dd class="font-semibold text-slate-800" x-text="parseFloat(installment) > 0 ? money(installment) : (parseFloat(amount) > 0 ? money(amount) : '—')"></dd>
                    </div>
                    <div class="flex justify-between px-5 py-3">
                        <dt class="text-slate-500">{{ __('Salaries') }}</dt>
                        <dd class="font-semibold text-slate-800" x-text="months || '—'"></dd>
                    </div>
                    <div class="flex justify-between px-5 py-3">
                        <dt class="text-slate-500">{{ __('Paid back by') }}</dt>
                        <dd class="font-semibold text-slate-800" x-text="lastMonth || '—'"></dd>
                    </div>
                </dl>
                <div class="hidden border-t border-slate-100 p-5 lg:block">
                    <button type="submit" class="w-full rounded-lg bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Give Advance') }}</button>
                    <p class="mt-2 text-center text-[11px] text-slate-400">{{ __('Payroll fills the cut in for you; HR can change it before approving.') }}</p>
                </div>
            </div>
        </div>
    </form>
</x-app-layout>
