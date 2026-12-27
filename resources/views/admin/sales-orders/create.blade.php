<x-app-layout>
    <x-slot name="title">{{ __('New Sales Order') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('New Sales Order') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Take a customer order. Stock leaves the site only when the order is delivered.') }}</p>
            </div>
            @if ($site)
            <p class="text-sm text-slate-500">
                {{ __('Deliver from Site') }}: <b class="text-slate-700">{{ $site->name }}</b>
                <a href="{{ route('sales-orders.create', ['site_id' => '']) }}" class="ml-1 font-medium text-accent-600 hover:underline">{{ __('change') }}</a>
            </p>
            @endif
        </div>
    </x-slot>

    @if (! $site)
        <div class="mx-auto max-w-md rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h3 class="font-semibold text-slate-800">{{ __('Pick the Factory or Outlet this order ships from.') }}</h3>
            <div class="mt-4 space-y-2">
                @foreach ($sites as $s)
                <a href="{{ route('sales-orders.create', ['site_id' => $s->id]) }}"
                   class="flex items-center justify-between rounded-xl px-4 py-3 ring-1 ring-slate-200 hover:bg-slate-50">
                    <span class="font-semibold text-slate-800">{{ $s->name }}</span>
                    <span class="text-xs text-slate-400">{{ $s->type }}</span>
                </a>
                @endforeach
            </div>
        </div>
    @else
        <div x-data="saleCart(@js(['itemOptions' => $itemOptions, 'discount' => old('discount'), 'lookupUrl' => route('sales-orders.lot-lookup', ['site_id' => $site->id])]))">
            <form method="POST" action="{{ route('sales-orders.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="site_id" value="{{ $site->id }}">

                <!-- Who and when, then the lots -->
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,380px)_180px]">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <x-input-label for="party_id" :value="__('Customer')" />
                                <x-party-quick-add type="customer" select="customer-select" />
                            </div>
                            <div class="mt-1">
                                <x-searchable-select id="customer-select" name="party_id" :options="$customers" :selected="old('party_id')"
                                                      placeholder="{{ __('Select a customer…') }}" />
                            </div>
                            <x-input-error class="mt-2" :messages="$errors->get('party_id')" />
                        </div>
                        <div>
                            <x-input-label for="order_date" :value="__('Order Date')" />
                            <x-text-input id="order_date" name="order_date" type="date" class="mt-1 block w-full"
                                          :value="old('order_date', now()->toDateString())" required />
                            <x-input-error class="mt-2" :messages="$errors->get('order_date')" />
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 md:grid-cols-2">
                        <div>
                            <x-input-label for="scan" :value="__('Scan or type a lot no')" />
                            <div class="mt-1 flex gap-2">
                                <input id="scan" type="text" x-model="scanCode" @keydown.enter.prevent="scan()" autofocus autocomplete="off"
                                       placeholder="{{ __('e.g. P-001-01-16') }}"
                                       class="block w-full rounded-lg border-accent-300 font-mono text-sm uppercase focus:border-accent-500 focus:ring-accent-500">
                                <button type="button" @click="scan()" class="shrink-0 rounded-lg bg-accent-600 px-4 text-sm font-semibold text-white hover:bg-accent-700">{{ __('Scan') }}</button>
                            </div>
                            <p class="mt-1 text-xs text-rose-600" x-show="scanError" x-text="scanError" x-cloak></p>
                            <p class="mt-1 text-xs text-slate-400" x-show="!scanError">{{ __('Scanning the same lot again adds one more piece.') }}</p>
                        </div>
                        <div>
                            <x-input-label :value="__('Or pick a lot')" />
                            <div class="relative mt-1" @click.outside="open = false">
                                <input type="text" x-model="query" @focus="open = true"
                                       placeholder="{{ __('Search lot no or item…') }}"
                                       class="block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                                <div x-show="open" x-cloak x-transition
                                     class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl bg-white py-1.5 shadow-lg ring-1 ring-slate-200">
                                    <template x-for="opt in filtered" :key="opt.id">
                                        <div @click="addItem(opt)"
                                             class="flex cursor-pointer items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-slate-50">
                                            <span x-text="opt.name" class="text-slate-700"></span>
                                            <span class="shrink-0 text-xs" :class="opt.balance > 0 ? 'text-slate-400' : 'text-rose-400'"
                                                  x-text="opt.balance + ' ' + (opt.unit || '') + ' {{ __('in stock') }}'"></span>
                                        </div>
                                    </template>
                                    <div x-show="filtered.length === 0" class="px-4 py-2 text-sm text-slate-400">{{ __('No matching items.') }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('items')" />
                </div>

                <!-- Cart -->
                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <th class="px-5 py-2.5 font-semibold">{{ __('Item') }}</th>
                                <th class="px-3 py-2.5 font-semibold text-right">{{ __('In Stock') }}</th>
                                <th class="px-3 py-2.5 font-semibold text-right">{{ __('Quantity') }}</th>
                                <th class="px-3 py-2.5 font-semibold text-right">{{ __('Unit Price') }}</th>
                                <th class="px-5 py-2.5 font-semibold text-right">{{ __('Line Total') }}</th>
                                <th class="w-10"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(item, i) in items" :key="item.id">
                                <tr class="align-top hover:bg-slate-50">
                                    <td class="px-5 py-3">
                                        <input type="hidden" :name="'items[' + i + '][item]'" :value="item.id">
                                        <span class="font-semibold text-slate-800" x-text="item.name"></span>
                                    </td>
                                    <td class="px-3 py-3 text-right text-slate-500"
                                        x-text="(itemOptions.find((o) => o.id === item.id)?.balance ?? 0) + ' ' + (item.unit || '')"></td>
                                    <td class="px-3 py-2 text-right">
                                        <input type="number" step="0.0001" min="0.0001"
                                               :name="'items[' + i + '][quantity]'" x-model.number="item.quantity"
                                               class="w-24 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0" required>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <input type="number" step="0.01" min="0"
                                               :name="'items[' + i + '][unit_price]'" x-model.number="item.unit_price"
                                               class="w-28 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0.00" required>
                                        <span class="mt-0.5 block text-[11px]" x-show="item.cost > 0"
                                              :class="Number(item.unit_price) < item.cost ? 'font-semibold text-rose-600' : 'text-slate-400'"
                                              x-text="'{{ __('Cost') }}: ' + Number(item.cost).toFixed(2)"></span>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-800"
                                        x-text="((Number(item.quantity) || 0) * (Number(item.unit_price) || 0)).toFixed(2)"></td>
                                    <td class="py-3 pr-4 text-right">
                                        <button type="button" @click="removeItem(item.id)" class="text-slate-400 hover:text-rose-600" title="{{ __('Remove') }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="items.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">{{ __('Scan or pick a lot to add it to the order.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </div>

                <!-- Note, then the money -->
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_380px]" x-show="items.length" x-cloak>
                    <div class="self-start rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <x-input-label for="note" :value="__('Note / Delivery Address (optional)')" />
                        <textarea id="note" name="note" rows="4"
                                  class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">{{ old('note') }}</textarea>
                        <x-input-error class="mt-2" :messages="$errors->get('note')" />
                    </div>

                    <x-bill-summary :accounts="$accounts" :total-label="__('Order Total')" :account-label="__('Received in')" :submit-label="__('Save Order')" />
                </div>
            </form>
        </div>
    @endif
</x-app-layout>
