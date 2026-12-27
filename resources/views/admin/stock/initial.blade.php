@php
    $tab = old('kind', request('tab', 'garment')) === 'material' ? 'material' : 'garment';
    $garmentOptions = $garments->map(fn ($g) => (object) ['id' => $g['id'], 'name' => $g['name'].' ('.$g['sku'].')']);
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Opening Quantity') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('Opening Quantity') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Stock already on hand — garments by size, fabric and accessories — with its cost. Garments entered here can be sold right away.') }}</p>
        </div>
    </x-slot>

    @if (! $site)
    <div class="mx-auto max-w-md rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h3 class="font-semibold text-slate-800">{{ __('Where is the stock?') }}</h3>
        <div class="mt-4 space-y-2">
            @foreach ($sites as $s)
            <a href="{{ route('stock.initial.index', ['site_id' => $s->id]) }}"
               class="flex items-center justify-between rounded-xl px-4 py-3 ring-1 ring-slate-200 hover:bg-slate-50">
                <span class="font-semibold text-slate-800">{{ $s->name }}</span>
                <span class="text-xs text-slate-400">{{ $s->type }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @else
    <div x-data="{ tab: @js($tab) }">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200">
                <button type="button" @click="tab = 'garment'" class="rounded-lg px-4 py-2 text-sm font-semibold transition"
                        :class="tab === 'garment' ? 'bg-brand-800 text-white' : 'text-slate-600 hover:bg-slate-50'">{{ __('Garments') }}</button>
                <button type="button" @click="tab = 'material'" class="rounded-lg px-4 py-2 text-sm font-semibold transition"
                        :class="tab === 'material' ? 'bg-brand-800 text-white' : 'text-slate-600 hover:bg-slate-50'">{{ __('Fabric & Accessories') }}</button>
            </div>
            <p class="text-sm text-slate-500">
                {{ $site->name }}
                <a href="{{ route('stock.initial.index', ['site_id' => '']) }}" class="ml-1 font-medium text-accent-600">{{ __('change') }}</a>
            </p>
        </div>

        {{-- Garments: pick an item, then the pieces and cost per size. --}}
        <form x-show="tab === 'garment'" method="POST" action="{{ route('stock.initial.store') }}"
              x-data="{
                  garments: @js($garments),
                  product: null,
                  rows: [],
                  lotInput: @js(old('kind') === 'garment' ? (string) old('lot_no') : ''),
                  // Same rule as the server: blank = next number, a bare number gets the item code.
                  get baseNo() {
                      const v = this.lotInput.trim();
                      if (! this.product) return '';
                      if (v === '') return this.product.next_base;
                      return /^\d+$/.test(v) ? this.product.sku + '-' + v.padStart(2, '0') : v;
                  },
                  lotNoFor(row) { return this.baseNo + '-' + row.suffix },
                  isExisting(row) { return this.product && this.product.lots.includes(this.lotNoFor(row)) },
                  pick(id) {
                      this.product = this.garments.find(g => String(g.id) === String(id)) || null;
                      this.rows = this.product ? this.product.sizes.map(s => ({ ...s, quantity: '', unit_cost: s.cost > 0 ? s.cost : '', price: '' })) : [];
                  },
                  get pieces() { return this.rows.reduce((t, r) => t + (parseFloat(r.quantity) || 0), 0) },
                  get value() { return this.rows.reduce((t, r) => t + (parseFloat(r.quantity) || 0) * (parseFloat(r.unit_cost) || 0), 0) },
                  money(v) { return (v || 0).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
                  init() { const old = @js(old('kind') === 'garment' ? old('product_id') : null); if (old) this.pick(old) },
              }"
              @option-selected-product_id.window="pick($event.detail ? $event.detail.id : null)">
            @csrf
            <input type="hidden" name="kind" value="garment">
            <input type="hidden" name="site_id" value="{{ $site->id }}">

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_300px] lg:items-start">
                <div class="space-y-4">
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <x-input-label :value="__('Garment')" />
                                <div class="mt-1">
                                    <x-searchable-select name="product_id" :options="$garmentOptions" :selected="old('kind') === 'garment' ? old('product_id') : null"
                                                         placeholder="{{ __('Search garments…') }}" />
                                </div>
                                <x-input-error class="mt-2" :messages="$errors->get('product_id')" />
                            </div>
                            <div>
                                <x-input-label for="g_moved_at" :value="__('As of Date')" />
                                <x-text-input id="g_moved_at" name="moved_at" type="date" class="mt-1 block w-full" :value="old('moved_at', now()->toDateString())" required />
                            </div>
                        </div>
                        <div class="mt-4">
                            <x-input-label for="lot_no" :value="__('Lot / Production No (optional)')" />
                            <x-text-input id="lot_no" name="lot_no" type="text" class="mt-1 block w-full sm:w-72" x-model="lotInput" placeholder="{{ __('Blank = next number of the item') }}" />
                            <p class="mt-1 text-xs text-slate-400">{{ __('A number alone gets the item code in front (2 → P-001-02), and the size is added to the end. A lot no already entered for a size adds to that lot at its cost.') }}</p>
                            <x-input-error class="mt-1" :messages="$errors->get('lot_no')" />
                        </div>
                    </div>

                    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden" x-show="product" x-cloak>
                        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                            <h3 class="font-semibold text-slate-800">{{ __('Pieces per size') }}</h3>
                            <span class="text-xs text-slate-400">{{ __('Leave a size blank to skip it') }}</span>
                        </div>
                        <div class="hidden grid-cols-[1fr_100px_110px_120px_120px] gap-3 bg-slate-50 px-5 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500 sm:grid">
                            <span>{{ __('Size') }}</span><span class="text-right">{{ __('In stock now') }}</span><span class="text-right">{{ __('Quantity') }}</span><span class="text-right">{{ __('Cost / pc') }}</span><span class="text-right">{{ __('Wholesale price / pc') }}</span>
                        </div>
                        <template x-for="(row, i) in rows" :key="i">
                            <div class="grid grid-cols-2 items-center gap-3 border-t border-slate-100 px-5 py-3 sm:grid-cols-[1fr_100px_110px_120px_120px]"
                                 :class="parseFloat(row.quantity) > 0 && 'bg-accent-50/40'">
                                <div>
                                    <span class="font-semibold text-slate-800" x-text="row.label"></span>
                                    {{-- The lot this size's pieces go into. --}}
                                    <span x-show="parseFloat(row.quantity) > 0" x-cloak class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                        <span class="text-slate-400">{{ __('Lot no') }}</span>
                                        <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-mono font-semibold text-brand-800 ring-1 ring-brand-100" x-text="lotNoFor(row)"></span>
                                        <span x-show="isExisting(row)" class="font-semibold text-amber-600">{{ __('adds to this lot') }}</span>
                                    </span>
                                    <input type="hidden" :name="'sizes[' + i + '][variant_id]'" :value="row.variant_id ?? ''">
                                </div>
                                <span class="text-right text-sm text-slate-500"><span class="sm:hidden">{{ __('In stock') }} </span><span x-text="row.balance"></span></span>
                                <label class="block">
                                    <span class="mb-1 block text-[11px] text-slate-400 sm:hidden">{{ __('Quantity') }}</span>
                                    <input type="number" step="1" min="0" :name="'sizes[' + i + '][quantity]'" x-model="row.quantity" placeholder="0"
                                           class="w-full rounded-lg border-slate-300 text-right font-semibold focus:border-accent-500 focus:ring-accent-500">
                                </label>
                                <label class="block">
                                    <span class="mb-1 block text-[11px] text-slate-400 sm:hidden">{{ __('Cost / pc') }}</span>
                                    <input type="number" step="0.01" min="0" :name="'sizes[' + i + '][unit_cost]'" x-model="row.unit_cost" placeholder="0.00"
                                           :required="parseFloat(row.quantity) > 0"
                                           class="w-full rounded-lg border-slate-300 text-right focus:border-accent-500 focus:ring-accent-500">
                                </label>
                                <label class="block">
                                    <span class="mb-1 block text-[11px] text-slate-400 sm:hidden">{{ __('Wholesale price / pc') }}</span>
                                    <input type="number" step="0.01" min="0" :name="'sizes[' + i + '][price]'" x-model="row.price" placeholder="0.00"
                                           class="w-full rounded-lg border-emerald-300 text-right focus:border-emerald-500 focus:ring-emerald-500">
                                </label>
                            </div>
                        </template>
                        @foreach ($errors->getMessages() as $key => $messages)
                            @if (old('kind') === 'garment' && str_starts_with($key, 'sizes'))
                            <x-input-error class="px-5 pb-3" :messages="$messages" />
                            @endif
                        @endforeach
                    </div>

                    <div x-show="!product" class="rounded-2xl border-2 border-dashed border-slate-200 p-8 text-center text-sm text-slate-400">
                        {{ __('Pick a garment to enter its pieces size by size.') }}
                    </div>
                </div>

                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden lg:sticky lg:top-6">
                    <div class="bg-gradient-to-br from-brand-900 to-brand-700 p-5 text-white">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-brand-200">{{ __('Opening quantity') }}</p>
                        <p class="mt-1 font-mono text-3xl font-black tabular-nums"><span x-text="pieces"></span> <span class="text-base font-semibold">{{ __('pcs') }}</span></p>
                        <p class="text-xs text-brand-200" x-text="product ? product.name : '{{ __('No garment picked') }}'"></p>
                    </div>
                    <div class="flex justify-between px-5 py-3 text-sm">
                        <span class="text-slate-500">{{ __('Stock value') }}</span>
                        <span class="font-semibold text-slate-800" x-text="money(value)"></span>
                    </div>
                    <div class="border-t border-slate-100 p-5">
                        <button type="submit" :disabled="pieces <= 0"
                                class="w-full rounded-lg bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50">{{ __('Save Opening Quantity') }}</button>
                    </div>
                </div>
            </div>
        </form>

        {{-- Fabric & accessories: any number of rows. --}}
        <form x-show="tab === 'material'" x-cloak method="POST" action="{{ route('stock.initial.store') }}"
              x-data="{
                  options: @js($materialOptions),
                  rows: @js(old('kind') === 'material' ? array_values(old('materials', [])) : []),
                  add() { this.rows.push({ item: '', quantity: '', unit_cost: '' }) },
                  option(id) { return this.options.find(o => o.id === id) || null },
                  setItem(row) { const o = this.option(row.item); if (o && !row.unit_cost && o.cost > 0) row.unit_cost = o.cost },
                  get value() { return this.rows.reduce((t, r) => t + (parseFloat(r.quantity) || 0) * (parseFloat(r.unit_cost) || 0), 0) },
                  money(v) { return (v || 0).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
                  init() { if (!this.rows.length) this.add() },
              }">
            @csrf
            <input type="hidden" name="kind" value="material">
            <input type="hidden" name="site_id" value="{{ $site->id }}">

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_300px] lg:items-start">
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-slate-800">{{ __('Fabric & accessories on hand') }}</h3>
                            <p class="text-xs text-slate-400">{{ __('Quantity in each item\'s own unit — goz, roll, pcs…') }}</p>
                        </div>
                        <div>
                            <x-input-label for="m_moved_at" :value="__('As of Date')" />
                            <x-text-input id="m_moved_at" name="moved_at" type="date" class="mt-1 block" :value="old('moved_at', now()->toDateString())" required />
                        </div>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(row, i) in rows" :key="i">
                            <div class="rounded-xl p-3 ring-1 ring-slate-200">
                                <div class="flex items-start gap-2">
                                    <select :name="'materials[' + i + '][item]'" x-model="row.item" @change="setItem(row)" required
                                            class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                                        <option value="">{{ __('Pick fabric or accessory…') }}</option>
                                        <template x-for="o in options" :key="o.id">
                                            <option :value="o.id" x-text="o.name" :selected="o.id === row.item"></option>
                                        </template>
                                    </select>
                                    <button type="button" @click="rows.splice(i, 1); if (!rows.length) add()" class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <label class="block">
                                        <span class="mb-1 block text-[11px] text-slate-400">{{ __('Quantity') }} <span x-show="option(row.item)?.unit" x-text="'(' + option(row.item)?.unit + ')'"></span></span>
                                        <input type="number" step="0.0001" min="0" :name="'materials[' + i + '][quantity]'" x-model="row.quantity" required placeholder="0"
                                               class="w-full rounded-lg border-slate-300 text-right font-semibold focus:border-accent-500 focus:ring-accent-500">
                                    </label>
                                    <label class="block">
                                        <span class="mb-1 block text-[11px] text-slate-400">{{ __('Cost per unit') }}</span>
                                        <input type="number" step="0.01" min="0" :name="'materials[' + i + '][unit_cost]'" x-model="row.unit_cost" required placeholder="0.00"
                                               class="w-full rounded-lg border-slate-300 text-right focus:border-accent-500 focus:ring-accent-500">
                                    </label>
                                </div>
                                <p x-show="option(row.item)" class="mt-1.5 text-[11px] text-slate-400">
                                    {{ __('In stock now') }}: <span x-text="option(row.item)?.balance"></span> <span x-text="option(row.item)?.unit"></span>
                                </p>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="add()" class="mt-3 inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-accent-700 ring-1 ring-accent-200 hover:bg-accent-50">
                        + {{ __('Add another') }}
                    </button>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (old('kind') === 'material' && str_starts_with($key, 'materials'))
                        <x-input-error class="mt-2" :messages="$messages" />
                        @endif
                    @endforeach
                    @if ($materialOptions->isEmpty())
                    <p class="mt-2 text-xs text-amber-600">{{ __('No fabric or accessory yet —') }} <a href="{{ route('products.create', ['type' => 'raw_material']) }}" class="underline">{{ __('add one') }}</a>.</p>
                    @endif
                </div>

                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden lg:sticky lg:top-6">
                    <div class="bg-gradient-to-br from-brand-900 to-brand-700 p-5 text-white">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-brand-200">{{ __('Stock value') }}</p>
                        <p class="mt-1 font-mono text-3xl font-black tabular-nums" x-text="money(value)"></p>
                        <p class="text-xs text-brand-200"><span x-text="rows.filter(r => r.item).length"></span> {{ __('item(s)') }}</p>
                    </div>
                    <div class="p-5">
                        <button type="submit" class="w-full rounded-lg bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Save Opening Quantity') }}</button>
                    </div>
                </div>
            </div>
        </form>

        @if ($recent->isNotEmpty())
        <div class="mt-6 rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-3">
                <h3 class="font-semibold text-slate-800">{{ __('Recent opening entries') }}</h3>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <th class="px-5 py-2 font-semibold">{{ __('Date') }}</th>
                        <th class="px-5 py-2 font-semibold">{{ __('Item') }}</th>
                        <th class="px-5 py-2 font-semibold">{{ __('Lot') }}</th>
                        <th class="px-5 py-2 font-semibold text-right">{{ __('Quantity') }}</th>
                        <th class="px-5 py-2 font-semibold text-right">{{ __('Cost') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($recent as $m)
                    <tr>
                        <td class="px-5 py-2 text-slate-500">{{ \Illuminate\Support\Carbon::parse($m->moved_at)->format('d M Y') }}</td>
                        <td class="px-5 py-2 font-semibold text-slate-800">{{ $m->product->name }}@if ($m->productVariant) <span class="font-normal text-slate-500">— {{ $m->productVariant->label }}</span>@endif</td>
                        <td class="px-5 py-2 font-mono text-slate-500">{{ $m->lot?->lot_no ?? '—' }}</td>
                        <td class="px-5 py-2 text-right tabular-nums">{{ $fmt($m->quantity) }} {{ $m->product->stockUnit?->short_name }}</td>
                        <td class="px-5 py-2 text-right tabular-nums text-slate-600">{{ number_format((float) $m->unit_cost, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
        @endif
    </div>
    @endif
</x-app-layout>
