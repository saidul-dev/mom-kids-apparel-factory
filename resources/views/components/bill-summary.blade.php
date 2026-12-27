@props([
    // Cash/bank accounts the money can go into or come out of.
    'accounts',
    'totalLabel',
    'accountLabel',
    'submitLabel',
])

{{-- Totals and the money that changes hands with the bill. Sits inside a
     cart form whose Alpine scope has subtotal, total and discount. --}}
<div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
     x-data="{
         pay: @js(old('payment_status', 'due')),
         paidAmount: @js(old('paid_amount', '')),
         get settled() { return this.pay === 'paid' ? total : (this.pay === 'partial' ? (parseFloat(this.paidAmount) || 0) : 0) },
         get due() { return Math.max(total - this.settled, 0) },
     }">
    <dl class="space-y-2 text-sm">
        <div class="flex items-center justify-between">
            <dt class="text-slate-500">{{ __('Subtotal') }}</dt>
            <dd class="font-semibold text-slate-800" x-text="subtotal.toFixed(2)"></dd>
        </div>
        <div class="flex items-center justify-between gap-3">
            <dt class="text-slate-500"><label for="discount">{{ __('Discount') }}</label></dt>
            <dd><input id="discount" name="discount" type="number" step="0.01" min="0" x-model="discount"
                       class="w-32 rounded-lg border-slate-300 py-1.5 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0.00"></dd>
        </div>
        <x-input-error :messages="$errors->get('discount')" />
        <div class="flex items-center justify-between border-t border-slate-100 pt-2">
            <dt class="font-semibold text-slate-700">{{ $totalLabel }}</dt>
            <dd class="text-xl font-bold text-brand-900" x-text="total.toFixed(2)"></dd>
        </div>
    </dl>

    <div class="mt-4 border-t border-slate-100 pt-4">
        <x-input-label :value="__('Payment')" />
        <div class="mt-1 grid grid-cols-3 rounded-lg bg-slate-100 p-0.5 text-sm font-semibold">
            @foreach (['due' => __('Not paid'), 'partial' => __('Partial'), 'paid' => __('Paid')] as $key => $label)
            <label class="cursor-pointer">
                <input type="radio" name="payment_status" value="{{ $key }}" x-model="pay" class="peer sr-only">
                <span class="block rounded-md px-2 py-1.5 text-center text-slate-500 transition peer-checked:bg-white peer-checked:text-brand-900 peer-checked:shadow-sm">{{ $label }}</span>
            </label>
            @endforeach
        </div>

        <div x-show="pay !== 'due'" x-cloak class="mt-3 space-y-3">
            <div x-show="pay === 'partial'">
                <x-input-label for="paid_amount" :value="__('Amount')" />
                <input id="paid_amount" name="paid_amount" type="number" step="0.01" min="0.01" x-model="paidAmount"
                       :disabled="pay !== 'partial'" :required="pay === 'partial'"
                       class="mt-1 block w-full rounded-lg border-slate-300 text-right text-sm font-semibold focus:border-accent-500 focus:ring-accent-500" placeholder="0.00">
                <x-input-error class="mt-1" :messages="$errors->get('paid_amount')" />
            </div>
            <div>
                <x-input-label for="ledger_account_id" :value="$accountLabel" />
                <select id="ledger_account_id" name="ledger_account_id" :disabled="pay === 'due'"
                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                    @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" @selected((int) old('ledger_account_id') === $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
                <x-input-error class="mt-1" :messages="$errors->get('ledger_account_id')" />
            </div>
        </div>

        <dl class="mt-3 space-y-1 text-sm" x-show="pay !== 'due'" x-cloak>
            <div class="flex justify-between"><dt class="text-slate-500">{{ __('Paid') }}</dt><dd class="font-semibold text-emerald-700" x-text="settled.toFixed(2)"></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">{{ __('Due') }}</dt><dd class="font-bold" :class="due > 0 ? 'text-rose-600' : 'text-slate-800'" x-text="due.toFixed(2)"></dd></div>
        </dl>
    </div>

    <button type="submit" :disabled="items.length === 0"
            class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-accent-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
        {{ $submitLabel }}
    </button>
    {{ $slot }}
</div>
