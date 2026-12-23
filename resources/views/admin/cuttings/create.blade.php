@php
    $appMode = auth()->user()->usesAppShell();
    $productOptions = $products->map(fn ($p) => (object) ['id' => $p['id'], 'name' => $p['name'].' ('.$p['sku'].')']);
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('New Cutting') }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('production-orders.index') }}" class="text-slate-400 hover:text-slate-600" title="{{ __('Back') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
            </a>
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('New Cutting') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('One item, all its sizes, and the fabric it took.') }}</p>
            </div>
        </div>
    </x-slot>

    @if (! $site)
        <div class="mx-auto max-w-3xl">
            <h3 class="mb-1 text-lg font-semibold text-slate-800">{{ __('Where is it being cut?') }}</h3>
            <p class="mb-5 text-sm text-slate-500">{{ __('Fabric is taken from this site\'s stock.') }}</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($sites->sortByDesc(fn ($s) => $s->type === 'Factory') as $s)
                <a href="{{ route('cuttings.create', ['site_id' => $s->id]) }}"
                   class="group flex items-center gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-brand-300">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl {{ $s->type === 'Factory' ? 'bg-brand-800 text-white' : 'bg-slate-100 text-slate-500' }}">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12"/></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-slate-800">{{ $s->name }}</span>
                        <span class="block text-xs text-slate-500">{{ $s->type }}</span>
                    </span>
                    <svg class="h-5 w-5 text-slate-300 group-hover:text-brand-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
                </a>
                @endforeach
            </div>
        </div>
    @else
    <div x-data="cuttingForm(@js([
            'products' => $products,
            'sizeValues' => $sizeValues,
            'fabricOptions' => $fabricOptions,
            'productId' => old('product_id'),
        ]))"
         @option-selected-product_id.window="pickProduct($event.detail ? $event.detail.id : null)">
        <form method="POST" action="{{ route('cuttings.store') }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:gap-5">
            @csrf
            <input type="hidden" name="site_id" value="{{ $site->id }}">

            @if ($errors->any())
            <div class="lg:col-span-3 rounded-xl bg-rose-50 p-4 text-sm text-rose-700 ring-1 ring-rose-200">
                <x-input-error :messages="$errors->all()" class="!text-rose-700" />
            </div>
            @endif

            <div class="space-y-4 lg:col-span-2">
                <!-- 1. Item -->
                <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-800 text-sm font-bold text-white">1</span>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-semibold text-slate-800">{{ __('What is being cut?') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('No.') }} <b class="font-mono text-slate-700">{{ $nextCuttingNo }}</b>
                                · {{ __('Lot no') }} <b class="font-mono text-slate-700" x-text="product ? product.next_no + '-…' : '—'">—</b> · {{ $site->name }}
                                <a href="{{ route('cuttings.create', ['site_id' => '']) }}" class="ml-1 font-medium text-accent-600">{{ __('change') }}</a></p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <x-input-label for="product_id" :value="__('Item')" />
                            <div class="mt-1">
                                <x-searchable-select name="product_id" :options="$productOptions" :selected="old('product_id')"
                                                     placeholder="{{ __('Search finished goods…') }}" />
                            </div>
                            @if ($products->isEmpty())
                            <p class="mt-1 text-xs text-amber-600">{{ __('No finished goods yet —') }} <a href="{{ route('products.create', ['type' => 'finished_good']) }}" class="underline">{{ __('add one') }}</a>.</p>
                            @endif
                        </div>
                        <div>
                            <x-input-label for="cutting_date" :value="__('Cutting Date')" />
                            <x-text-input id="cutting_date" name="cutting_date" type="date" class="mt-1 block w-full"
                                          :value="old('cutting_date', now()->toDateString())" required />
                        </div>
                    </div>
                </section>

                <!-- 2. Sizes -->
                <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-800 text-sm font-bold text-white">2</span>
                        <div>
                            <h3 class="font-semibold text-slate-800">{{ __('Pieces cut per size') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('Leave a size blank if it was not cut this time.') }}</p>
                        </div>
                    </div>

                    <div x-show="!product" class="rounded-xl border-2 border-dashed border-slate-200 p-6 text-center text-sm text-slate-400">
                        {{ __('Pick the item first — its sizes show up here.') }}
                    </div>

                    <div x-show="product" x-cloak>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <template x-for="(row, i) in sizes" :key="row.key">
                                <label class="flex items-center gap-3 rounded-xl p-2 pl-4 ring-1 transition"
                                       :class="Number(row.pcs) > 0 ? 'bg-brand-50 ring-brand-300' : 'bg-slate-50 ring-slate-200'">
                                    <input type="hidden" :name="'sizes[' + i + '][variant_id]'" :value="row.variant_id || ''">
                                    <input type="hidden" :name="'sizes[' + i + '][size_value_id]'" :value="row.size_value_id || ''">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-base font-bold text-slate-800" x-text="row.label"></span>
                                        <span class="block text-[11px] text-accent-600" x-show="row.isNew">{{ __('new size for this item') }}</span>
                                    </span>
                                    <span class="flex items-center overflow-hidden rounded-lg bg-white ring-1 ring-slate-300 focus-within:ring-2 focus-within:ring-accent-500">
                                        <input type="number" min="0" step="1" inputmode="numeric" placeholder="0"
                                               :name="'sizes[' + i + '][pcs]'" x-model="row.pcs"
                                               class="w-20 border-0 py-2.5 text-right text-lg font-bold focus:ring-0">
                                        <span class="bg-slate-100 px-3 py-3 text-xs font-semibold text-slate-500">{{ __('pcs') }}</span>
                                    </span>
                                    <button type="button" x-show="row.isNew" @click="removeSize(i)" class="rounded-lg p-2 text-slate-400 hover:text-rose-600" aria-label="{{ __('Remove') }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                    </button>
                                </label>
                            </template>
                        </div>

                        <div class="mt-3" x-show="product && product.can_add_sizes && missingSizes.length" x-data="{ adding: false }">
                            <button type="button" @click="adding = !adding"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-accent-700 ring-1 ring-accent-200 hover:bg-accent-50">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                {{ __('Add size') }}
                            </button>
                            <div x-show="adding" x-cloak class="mt-2 flex flex-wrap gap-2">
                                <template x-for="v in missingSizes" :key="v.id">
                                    <button type="button" @click="addSize(v); adding = false"
                                            class="rounded-full bg-slate-100 px-3.5 py-1.5 text-sm font-semibold text-slate-700 hover:bg-accent-100 hover:text-accent-800" x-text="v.value"></button>
                                </template>
                            </div>
                        </div>

                        <div class="mt-4 flex items-center justify-between rounded-xl bg-slate-900 px-4 py-3 text-white">
                            <span class="text-sm text-slate-300" x-text="cutSizes + ' {{ __('size(s)') }}'"></span>
                            <span class="text-xl font-bold" x-text="totalPcs + ' {{ __('pcs') }}'"></span>
                        </div>
                    </div>
                </section>

                <!-- 3. Fabric -->
                <section class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-800 text-sm font-bold text-white">3</span>
                        <div>
                            <h3 class="font-semibold text-slate-800">{{ __('Fabric used') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('Each fabric, how much in its own unit, and a photo if you like.') }}</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(f, i) in fabrics" :key="f.key">
                            <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                                <div class="flex gap-3">
                                    <label class="relative grid h-20 w-20 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-xl bg-white text-slate-400 ring-1 ring-slate-300 hover:ring-accent-400">
                                        <img x-show="f.preview" :src="f.preview" class="h-full w-full object-cover" alt="">
                                        <span x-show="!f.preview" class="flex flex-col items-center gap-0.5 text-[10px] font-semibold leading-tight">
                                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z"/></svg>
                                            {{ __('Photo') }}
                                        </span>
                                        <input type="file" accept="image/*" data-compress="100" class="hidden"
                                               :name="'fabrics[' + i + '][image]'" @change="setPhoto(f, $event)">
                                    </label>

                                    <div class="min-w-0 flex-1 space-y-2">
                                        <div class="flex items-start gap-2">
                                            <select :name="'fabrics[' + i + '][item]'" x-model="f.item" required
                                                    class="block w-full min-w-0 rounded-lg border-slate-300 py-2 text-sm focus:border-accent-500 focus:ring-accent-500">
                                                <option value="">{{ __('Pick fabric…') }}</option>
                                                <template x-for="o in fabricOptions" :key="o.id">
                                                    <option :value="o.id" x-text="o.name" :selected="o.id === f.item"
                                                            :disabled="o.id !== f.item && fabrics.some((x) => x.item === o.id)"></option>
                                                </template>
                                            </select>
                                            <button type="button" @click="removeFabric(i)" x-show="fabrics.length > 1"
                                                    class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="{{ __('Remove') }}">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="flex flex-1 items-center overflow-hidden rounded-lg bg-white ring-1 ring-slate-300 focus-within:ring-2 focus-within:ring-accent-500">
                                                <input type="number" step="0.01" min="0.01" inputmode="decimal" placeholder="0" required
                                                       :name="'fabrics[' + i + '][quantity]'" x-model="f.quantity"
                                                       class="w-full min-w-0 border-0 py-2 text-right text-lg font-semibold focus:ring-0">
                                                <span class="shrink-0 bg-slate-100 px-3 py-2.5 text-sm font-medium text-slate-600" x-text="optionFor(f)?.unit || ''"></span>
                                            </span>
                                        </div>
                                        <p class="text-xs" x-show="optionFor(f)"
                                           :class="Number(f.quantity) > (optionFor(f)?.balance || 0) ? 'font-semibold text-rose-600' : 'text-slate-500'"
                                           x-text="'{{ __('In stock') }}: ' + (optionFor(f)?.balance ?? 0) + ' ' + (optionFor(f)?.unit || '')"></p>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <button type="button" @click="addFabric()"
                            class="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 py-3 text-sm font-semibold text-slate-500 hover:border-accent-400 hover:text-accent-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        {{ __('Another fabric') }}
                    </button>
                    @if ($fabricOptions->isEmpty())
                    <p class="mt-2 text-xs text-amber-600">{{ __('No fabric in stock at :site — purchase fabric first, or mark the item as Fabric under Fabric & Accessories.', ['site' => $site->name]) }}</p>
                    @endif

                    <div class="mt-4">
                        <x-input-label for="note" :value="__('Note (optional)')" />
                        <x-text-input id="note" name="note" type="text" class="mt-1 block w-full" :value="old('note')"
                                      placeholder="{{ __('e.g. cutting master, remarks') }}" />
                    </div>
                </section>
            </div>

            <!-- Summary (desktop) -->
            <aside class="h-fit lg:sticky lg:top-6">
                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <div class="bg-gradient-to-r from-brand-900 to-brand-700 px-5 py-4 text-white">
                        <span class="block text-[11px] font-semibold uppercase tracking-widest text-brand-200">{{ __('Cutting') }}</span>
                        <span class="mt-1 block font-mono text-xl font-bold">{{ $nextCuttingNo }}</span>
                        <span class="block text-xs text-brand-200">{{ __('Lot no') }} <b class="font-mono text-white" x-text="product ? product.next_no + '-…' : '—'">—</b></span>
                    </div>
                    <dl class="divide-y divide-slate-100 text-sm">
                        <div class="flex justify-between gap-3 px-5 py-3">
                            <dt class="text-slate-500">{{ __('Item') }}</dt>
                            <dd class="truncate text-right font-semibold text-slate-800" x-text="product ? product.name : '—'"></dd>
                        </div>
                        <div class="px-5 py-3">
                            <dt class="text-slate-500">{{ __('Sizes') }}</dt>
                            <dd class="mt-1 space-y-1">
                                <template x-for="row in sizes.filter((r) => Number(r.pcs) > 0)" :key="row.key">
                                    <div class="flex justify-between"><span class="text-slate-700" x-text="row.label"></span><b x-text="row.pcs + ' {{ __('pcs') }}'"></b></div>
                                </template>
                                <span x-show="!cutSizes" class="text-slate-400">—</span>
                            </dd>
                        </div>
                        <div class="px-5 py-3">
                            <dt class="text-slate-500">{{ __('Fabric') }}</dt>
                            <dd class="mt-1 space-y-1">
                                <template x-for="f in fabrics.filter((x) => x.item)" :key="f.key">
                                    <div class="flex justify-between gap-2">
                                        <span class="truncate text-slate-700" x-text="optionFor(f)?.name.replace(/\s\([^)]*\)$/, '')"></span>
                                        <b class="shrink-0" x-text="(Number(f.quantity) || 0) + ' ' + (optionFor(f)?.unit || '')"></b>
                                    </div>
                                </template>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between px-5 py-3">
                            <dt class="text-slate-500">{{ __('Total pieces') }}</dt>
                            <dd class="text-xl font-bold text-brand-900" x-text="totalPcs + ' {{ __('pcs') }}'"></dd>
                        </div>
                    </dl>
                    <div class="border-t border-slate-100 p-5 max-lg:hidden">
                        <button type="submit" :disabled="!ready"
                                class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-40">
                            {{ __('Save Cutting') }}
                        </button>
                        <p class="mt-2 text-center text-xs text-slate-400" x-show="!ready">{{ __('Pick the item, pieces per size and the fabric') }}</p>
                    </div>
                </div>
            </aside>

            {{-- Phone: save bar always in reach. --}}
            <div class="h-20 lg:hidden"></div>
            <div class="fixed inset-x-0 z-20 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:hidden"
                 style="bottom: {{ $appMode ? 'calc(4rem + env(safe-area-inset-bottom))' : 'env(safe-area-inset-bottom)' }}">
                <div class="mx-auto flex max-w-md items-center gap-3">
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="font-bold text-brand-900" x-text="totalPcs + ' {{ __('pcs') }} · ' + cutSizes + ' {{ __('size(s)') }}'"></p>
                        <p class="truncate text-xs text-slate-500" x-text="product ? product.name : '{{ __('Pick the item') }}'"></p>
                    </div>
                    <button type="submit" :disabled="!ready"
                            class="rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-40">
                        {{ __('Save Cutting') }}
                    </button>
                </div>
            </div>
        </form>
    </div>
    @endif
</x-app-layout>
