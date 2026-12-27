<x-app-layout>
    <x-slot name="title">{{ __('New Purchase') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('New Purchase') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Receive fabric / raw material from a supplier — stock is added at the selected Site immediately.') }}</p>
            </div>
            @if ($site)
            <p class="text-sm text-slate-500">
                {{ __('Receive at Site') }}: <b class="text-slate-700">{{ $site->name }}</b>
                <a href="{{ route('purchases.create', ['site_id' => '']) }}" class="ml-1 font-medium text-accent-600 hover:underline">{{ __('change') }}</a>
            </p>
            @endif
        </div>
    </x-slot>

    @if (! $site)
        <div class="mx-auto max-w-md rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h3 class="font-semibold text-slate-800">{{ __('Pick the Site receiving the goods (usually the Factory).') }}</h3>
            <div class="mt-4 space-y-2">
                @foreach ($sites as $s)
                <a href="{{ route('purchases.create', ['site_id' => $s->id]) }}"
                   class="flex items-center justify-between rounded-xl px-4 py-3 ring-1 ring-slate-200 hover:bg-slate-50">
                    <span class="font-semibold text-slate-800">{{ $s->name }}</span>
                    <span class="text-xs text-slate-400">{{ $s->type }}</span>
                </a>
                @endforeach
            </div>
        </div>
    @else
        <div x-data="purchaseCart(@js(['itemOptions' => $itemOptions, 'discount' => old('discount')]))">
            <form method="POST" action="{{ route('purchases.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="site_id" value="{{ $site->id }}">

                <!-- Who, when, then the items -->
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,380px)_180px_220px]">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <x-input-label for="party_id" :value="__('Supplier')" />
                                <x-party-quick-add type="supplier" select="supplier-select" />
                            </div>
                            <div class="mt-1">
                                <x-searchable-select id="supplier-select" name="party_id" :options="$suppliers" :selected="old('party_id')"
                                                      placeholder="{{ __('Select a supplier…') }}" />
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('party_id')" />
                        </div>
                        <div>
                            <x-input-label for="purchase_date" :value="__('Purchase Date')" />
                            <x-text-input id="purchase_date" name="purchase_date" type="date" class="mt-1 block w-full"
                                          :value="old('purchase_date', now()->toDateString())" required />
                            <x-input-error class="mt-2" :messages="$errors->get('purchase_date')" />
                        </div>
                        <div>
                            <x-input-label for="supplier_invoice_no" :value="__('Supplier Invoice No. (optional)')" />
                            <x-text-input id="supplier_invoice_no" name="supplier_invoice_no" type="text" class="mt-1 block w-full"
                                          :value="old('supplier_invoice_no')" />
                            <x-input-error class="mt-2" :messages="$errors->get('supplier_invoice_no')" />
                        </div>
                    </div>

                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <x-input-label :value="__('Add Item')" />
                        <div class="relative mt-1 max-w-xl" @click.outside="open = false">
                            <input type="text" x-model="query" @focus="open = true"
                                   placeholder="{{ __('Search fabric, thread, accessories…') }}"
                                   class="block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                            <div x-show="open" x-cloak x-transition
                                 class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl bg-white py-1.5 shadow-lg ring-1 ring-slate-200">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <div @click="addItem(opt)"
                                         class="flex cursor-pointer items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-slate-50">
                                        <span x-text="opt.name" class="text-slate-700"></span>
                                        <span class="shrink-0 text-xs text-slate-400" x-text="opt.balance + ' ' + (opt.unit || '') + ' {{ __('in stock') }}'"></span>
                                    </div>
                                </template>
                                <div x-show="filtered.length === 0" class="px-4 py-2 text-sm text-slate-400">{{ __('No matching items.') }}</div>
                            </div>
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('items')" />
                    </div>
                </div>

                <!-- Cart -->
                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <th class="px-5 py-2.5 font-semibold">{{ __('Item') }}</th>
                                <th class="px-3 py-2.5 font-semibold text-right">{{ __('Quantity') }}</th>
                                <th class="px-3 py-2.5 font-semibold text-right">{{ __('Unit Cost') }}</th>
                                <th class="px-5 py-2.5 font-semibold text-right">{{ __('Line Total') }}</th>
                                <th class="w-10"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(item, i) in items" :key="item.id">
                                <tr class="hover:bg-slate-50">
                                    <td class="px-5 py-3">
                                        <input type="hidden" :name="'items[' + i + '][item]'" :value="item.id">
                                        <span class="font-semibold text-slate-800" x-text="item.name"></span>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <input type="number" step="0.0001" min="0.0001"
                                                   :name="'items[' + i + '][quantity]'" x-model.number="item.quantity"
                                                   class="w-24 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0" required>
                                            <span class="w-8 text-left text-xs text-slate-400" x-text="item.unit || ''"></span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <input type="number" step="0.0001" min="0"
                                               :name="'items[' + i + '][unit_cost]'" x-model.number="item.unit_cost"
                                               class="w-28 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0.00" required>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-800"
                                        x-text="((Number(item.quantity) || 0) * (Number(item.unit_cost) || 0)).toFixed(2)"></td>
                                    <td class="py-3 pr-4 text-right">
                                        <button type="button" @click="removeItem(item.id)" class="text-slate-400 hover:text-rose-600" title="{{ __('Remove') }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="items.length === 0">
                                <td colspan="5" class="px-5 py-8 text-center text-sm text-slate-400">{{ __('Search above and pick an item to add it.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </div>

                <!-- Note, then the money -->
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_380px]" x-show="items.length" x-cloak>
                    <div class="self-start rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <x-input-label for="note" :value="__('Note (optional)')" />
                        <textarea id="note" name="note" rows="4"
                                  class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">{{ old('note') }}</textarea>
                        <x-input-error class="mt-2" :messages="$errors->get('note')" />
                    </div>

                    <x-bill-summary :accounts="$accounts" :total-label="__('Total Payable')" :account-label="__('Paid from')" :submit-label="__('Save Purchase')">
                        <p class="mt-2 text-xs text-slate-400">{{ __('What is not paid now stays on the supplier\'s payable balance — pay it later from this purchase or Accounts → Payments.') }}</p>
                    </x-bill-summary>
                </div>
            </form>
        </div>
    @endif
</x-app-layout>
