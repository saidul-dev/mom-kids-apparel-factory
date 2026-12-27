{{-- The costing of one size lot: the costing page shows it alone, the
     cutting page in a drawer per size. Needs $order, $pcs, $locked,
     $itemNames; $inDrawer for the drawer, $back = 'production' when the
     drawer is on the production page (saving returns there). Old input and errors belong to the
     size whose form was sent (_costing). --}}
@php
    $inDrawer = $inDrawer ?? false;
    $appMode = auth()->user()->usesAppShell();
    $label = $order->productVariant?->label ?? __('All pieces');
    $mine = ! $inDrawer || (int) old('_costing') === $order->id;
    $oldLines = $mine ? old('lines') : null;
    $lines = $oldLines !== null
        ? collect($oldLines)->map(fn ($l) => ['name' => $l['name'] ?? '', 'amount' => $l['amount'] ?? ''])->values()
        : $order->costLines->map(fn ($l) => ['name' => $l->name, 'amount' => (float) $l->amount])->values();
    // Labour comes in at this size's piece rates: a new costing starts with
    // it, a saved one gets any line it is missing (typed amounts are kept).
    $rateLines = $locked || $oldLines !== null ? [] : $order->pieceRateCostLines();
    if ($rateLines && $lines->isEmpty()) {
        $lines = collect([['name' => $itemNames[0] ?? '', 'amount' => '']]);
    }
    foreach ($rateLines as $rateName => $rate) {
        if (! $lines->contains(fn ($l) => $l['name'] === $rateName)) {
            $lines->push(['name' => $rateName, 'amount' => $rate]);
        }
    }
    $priceNow = $order->lot?->price !== null ? (float) $order->lot->price : '';
@endphp
<div x-data="costingForm(@js(['names' => $itemNames, 'pcs' => $pcs, 'lines' => $lines, 'price' => $mine ? old('price', $priceNow) : $priceNow]))">
    @if ($locked)
    <div class="mb-4 flex items-start gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200">
        <svg class="mt-0.5 h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
        <span>{{ __('This size is already in finished stock at this cost, so the costing is locked.') }}</span>
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="divide-y divide-slate-100">
            @forelse ($order->costLines as $line)
            <div class="flex justify-between px-5 py-3 text-sm">
                <span class="text-slate-700">{{ $line->name }}</span>
                <b class="text-slate-800">{{ number_format($line->amount, 2) }}</b>
            </div>
            @empty
            <p class="px-5 py-4 text-sm text-slate-400">{{ __('No costing was entered.') }}</p>
            @endforelse
        </div>
        <div class="flex justify-between bg-slate-900 px-5 py-4 text-white">
            <span>{{ __('Cost per pc') }}</span>
            <b class="text-xl">{{ number_format($order->costPerPiece() ?? 0, 2) }}</b>
        </div>
    </div>

    @if ($order->lot)
    <form method="POST" action="{{ route('lots.update', $order->lot) }}" class="mt-4 rounded-2xl bg-emerald-50 p-4 ring-1 ring-emerald-200">
        @csrf
        @method('PATCH')
        <input type="hidden" name="_costing" value="{{ $order->id }}">
        <label for="price-{{ $order->id }}" class="block text-sm font-semibold text-emerald-900">{{ __('Wholesale price / pc') }}</label>
        <div class="mt-1 flex items-center gap-3">
            <input id="price-{{ $order->id }}" name="price" type="number" step="0.01" min="0" inputmode="decimal" placeholder="0.00"
                   value="{{ $mine ? old('price', $priceNow) : $priceNow }}"
                   class="w-36 rounded-lg border-emerald-300 py-2.5 text-right text-base font-semibold focus:border-emerald-500 focus:ring-emerald-500">
            <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">{{ __('Save Price') }}</button>
        </div>
        @if ($mine)<x-input-error class="mt-1" :messages="$errors->get('price')" />@endif
    </form>
    @endif
    @else
    <form method="POST" action="{{ route('production-orders.costing.update', $order) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="_costing" value="{{ $order->id }}">
        @if (! empty($back))
        <input type="hidden" name="_back" value="{{ $back }}">
        @endif

        @if ($mine && $errors->any())
        <div class="mb-4 rounded-xl bg-rose-50 p-4 ring-1 ring-rose-200">
            <x-input-error :messages="$errors->all()" />
        </div>
        @endif

        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
            <div class="mb-3 flex items-baseline justify-between">
                <h3 class="font-semibold text-slate-800">{{ __('Cost of one piece') }}</h3>
                <span class="text-xs text-slate-400">{{ __('amount per pc') }}</span>
            </div>

            <div class="space-y-2">
                <template x-for="(line, i) in lines" :key="line.key">
                    <div class="rounded-xl bg-slate-50 p-2 ring-1 ring-slate-200">
                        <div class="flex items-center gap-2">
                            <select x-model="line.choice" class="block min-w-0 flex-1 rounded-lg border-slate-300 py-2.5 text-sm focus:border-accent-500 focus:ring-accent-500">
                                <option value="">{{ __('Pick…') }}</option>
                                <template x-for="n in names" :key="n">
                                    <option :value="n" x-text="n" :selected="n === line.choice"></option>
                                </template>
                                <option value="__other" :selected="line.choice === '__other'">{{ __('Other…') }}</option>
                            </select>
                            <input type="number" step="0.01" min="0" inputmode="decimal" placeholder="0.00" required
                                   :name="'lines[' + i + '][amount]'" x-model="line.amount"
                                   class="w-28 rounded-lg border-slate-300 py-2.5 text-right text-base font-semibold focus:border-accent-500 focus:ring-accent-500">
                            <button type="button" @click="removeLine(i)" x-show="lines.length > 1"
                                    class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="{{ __('Remove') }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                        <input type="text" x-show="line.choice === '__other'" x-model="line.other" maxlength="100"
                               placeholder="{{ __('Name, e.g. Belt') }}"
                               class="mt-2 block w-full rounded-lg border-slate-300 py-2 text-sm focus:border-accent-500 focus:ring-accent-500">
                        <input type="hidden" :name="'lines[' + i + '][name]'" :value="nameOf(line)">
                    </div>
                </template>
            </div>

            <button type="button" @click="addLine()"
                    class="mt-3 inline-flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 py-3 text-sm font-semibold text-slate-500 hover:border-accent-400 hover:text-accent-700">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('Another cost') }}
            </button>

            <div class="mt-4 space-y-1 rounded-xl bg-slate-900 px-4 py-3 text-white">
                <div class="flex items-baseline justify-between">
                    <span class="text-sm text-slate-300">{{ __('Cost per pc') }}</span>
                    <span class="text-2xl font-bold" x-text="money(perPiece)"></span>
                </div>
                <div class="flex items-baseline justify-between text-sm text-slate-300">
                    <span x-text="'× ' + pcs + ' {{ __('pcs') }}'"></span>
                    <span x-text="money(perPiece * pcs)"></span>
                </div>
            </div>
            <p class="mt-2 text-xs text-slate-400">{{ __('You can change this until the first pieces of this size go to Blister / Poly.') }}</p>
            @if ($rateLines)
            <p class="mt-1 text-xs text-slate-400">{{ __('Sewing, finishing and packing come from the piece rates of this size (HRM → Piece Rates).') }}</p>
            @endif

            <div class="mt-4 rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-200">
                <label for="price-{{ $order->id }}" class="block text-sm font-semibold text-emerald-900">{{ __('Wholesale price / pc') }}</label>
                <div class="mt-1 flex items-center gap-3">
                    <input id="price-{{ $order->id }}" name="price" type="number" step="0.01" min="0" inputmode="decimal" placeholder="0.00" x-model="price"
                           class="w-36 rounded-lg border-emerald-300 py-2.5 text-right text-base font-semibold focus:border-emerald-500 focus:ring-emerald-500">
                    <span class="text-sm" x-show="price !== '' && price !== null" :class="margin >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                          x-text="'{{ __('Margin') }}: ' + money(margin) + ' / pc'"></span>
                </div>
                <p class="mt-1 text-xs text-emerald-800/70">{{ __('Filled in when this lot is scanned on a sales order. Can be changed later, even after the cost is locked.') }}</p>
                @if ($mine)<x-input-error class="mt-1" :messages="$errors->get('price')" />@endif
            </div>
        </div>

        @if ($inDrawer)
        <div class="sticky bottom-0 -mx-4 mt-4 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
        @else
        <div class="h-20 lg:hidden"></div>
        <div class="fixed inset-x-0 z-20 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:static lg:mt-4 lg:border-0 lg:bg-transparent lg:p-0"
             style="bottom: {{ $appMode ? 'calc(4rem + env(safe-area-inset-bottom))' : 'env(safe-area-inset-bottom)' }}">
        @endif
            <div class="mx-auto flex max-w-2xl items-center gap-3">
                <div class="min-w-0 flex-1 text-sm {{ $inDrawer ? '' : 'lg:hidden' }}">
                    <p class="font-bold text-brand-900" x-text="money(perPiece) + ' / pc'"></p>
                    <p class="text-xs text-slate-500">{{ $label }}</p>
                </div>
                <button type="submit" class="rounded-xl bg-brand-800 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                    {{ __('Save Costing') }}
                </button>
            </div>
        </div>
    </form>
    @endif
</div>
