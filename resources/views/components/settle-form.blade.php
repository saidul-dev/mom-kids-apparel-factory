@props([
    'action',
    'due',
    'accounts',
    // Name of the date field the controller expects.
    'dateName',
    'buttonLabel',
    'accountLabel',
])

{{-- Money put against a bill after it was entered: a button showing what
     is due, opening a one-line form. Opens again after a failed save. --}}
<div x-data="{ open: {{ $errors->hasAny(['amount', 'ledger_account_id', $dateName]) ? 'true' : 'false' }} }">
    <button type="button" x-show="! open" @click="open = true"
            class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
        {{ $buttonLabel }}
        <span class="rounded-md bg-white/20 px-1.5 text-xs">{{ __('due') }} {{ number_format($due, 2) }}</span>
    </button>

    <form x-show="open" x-cloak method="POST" action="{{ $action }}"
          class="grid grid-cols-1 items-end gap-3 rounded-xl bg-emerald-50/60 p-4 ring-1 ring-emerald-200 sm:grid-cols-[160px_minmax(0,1fr)_170px_auto]">
        @csrf
        <div>
            <x-input-label for="settle_amount" :value="__('Amount')" />
            <input id="settle_amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $due }}" required
                   value="{{ old('amount', $due) }}"
                   class="mt-1 block w-full rounded-lg border-slate-300 text-right text-sm font-semibold focus:border-accent-500 focus:ring-accent-500">
        </div>
        <div>
            <x-input-label for="settle_account" :value="$accountLabel" />
            <select id="settle_account" name="ledger_account_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected((int) old('ledger_account_id') === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="settle_date" :value="__('Date')" />
            <input id="settle_date" name="{{ $dateName }}" type="date" required value="{{ old($dateName, now()->toDateString()) }}"
                   class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">{{ __('Save') }}</button>
            <button type="button" @click="open = false" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-500 hover:bg-white">{{ __('Cancel') }}</button>
        </div>
        <div class="sm:col-span-4">
            <x-input-error :messages="$errors->get('amount')" />
            <x-input-error :messages="$errors->get('ledger_account_id')" />
            <x-input-error :messages="$errors->get($dateName)" />
        </div>
    </form>
</div>
