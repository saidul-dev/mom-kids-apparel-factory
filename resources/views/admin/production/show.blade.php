@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $unit = $order->product->stockUnit?->short_name ?? 'Pcs';
    $cut = $totals['cutting'];
    $pct = fn ($v) => $cut > 0 ? min(100, round($v / $cut * 100)) : 0;
    $color = [
        'cutting' => ['dot' => 'bg-amber-400', 'soft' => 'bg-amber-50 ring-amber-200', 'text' => 'text-amber-700', 'btn' => 'bg-amber-500 hover:bg-amber-600', 'chip' => 'bg-amber-50 text-amber-700 ring-amber-200'],
        'sewing' => ['dot' => 'bg-sky-500', 'soft' => 'bg-sky-50 ring-sky-200', 'text' => 'text-sky-700', 'btn' => 'bg-sky-600 hover:bg-sky-700', 'chip' => 'bg-sky-50 text-sky-700 ring-sky-200'],
        'finishing' => ['dot' => 'bg-violet-500', 'soft' => 'bg-violet-50 ring-violet-200', 'text' => 'text-violet-700', 'btn' => 'bg-violet-600 hover:bg-violet-700', 'chip' => 'bg-violet-50 text-violet-700 ring-violet-200'],
        'packing' => ['dot' => 'bg-emerald-500', 'soft' => 'bg-emerald-50 ring-emerald-200', 'text' => 'text-emerald-700', 'btn' => 'bg-emerald-600 hover:bg-emerald-700', 'chip' => 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
    ];
    // What each stage card shows: pieces sitting there now, and how many have passed through it.
    $pipeline = [
        ['key' => 'cutting', 'label' => __('Cutting'), 'now' => $current['cutting'], 'nowLabel' => __('waiting for sewing'), 'total' => $totals['cutting'], 'totalLabel' => __('pcs cut')],
        ['key' => 'sewing', 'label' => __('Sewing'), 'now' => $current['sewing'], 'nowLabel' => __('waiting for finishing'), 'total' => $totals['sewing'], 'totalLabel' => __('pcs sewn')],
        ['key' => 'finishing', 'label' => __('Finishing (Iron)'), 'now' => $current['finishing'], 'nowLabel' => __('waiting for blister'), 'total' => $totals['finishing'], 'totalLabel' => __('pcs ironed')],
        ['key' => 'packing', 'label' => __('Finished (Blister / Poly)'), 'now' => $current['stock'], 'nowLabel' => __('in finished stock'), 'total' => null, 'totalLabel' => null],
    ];
    $quick = [
        'sewing' => [__('Sewing'), __('from cutting')],
        'finishing' => [__('Finishing (Iron)'), __('from sewing')],
        'packing' => [__('Blister / Poly'), __('from finishing → finished stock')],
    ];
    $materials = $fabrics->concat($accessories);
    // Costs are for whoever closes lots (manager/admin), not the floor supervisor.
    $seesCost = auth()->user()->can('production.approve');
@endphp
<x-app-layout>
    <x-slot name="title">{{ $order->production_no }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('production-orders.index') }}" class="text-slate-400 hover:text-slate-600" title="{{ __('Back') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
            </a>
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Production Tracking') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Everything about this production on one screen') }}</p>
            </div>
        </div>
    </x-slot>


    <div class="flex flex-col gap-3"
         x-data="{ costing: {{ $seesCost && (int) old('_costing') === $order->id ? 'true' : 'false' }} }"
         @keydown.escape.window="costing = false">
    <!-- Header: what this lot is, where it came from, and how far along -->
    <div class="rounded-2xl bg-gradient-to-r from-brand-900 to-brand-700 px-5 py-4 text-white shadow-sm">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            @if ($order->design_image_url)
            <a href="{{ $order->design_image_url }}" target="_blank" class="block h-14 w-14 shrink-0 overflow-hidden rounded-xl ring-2 ring-white/30">
                <img src="{{ $order->design_image_url }}" alt="" class="h-full w-full object-cover">
            </a>
            @endif
            <div class="min-w-0">
                <span class="block text-[10px] font-semibold uppercase tracking-widest text-brand-200">{{ __('Tracking No.') }}</span>
                <span class="block font-mono text-2xl font-bold leading-tight tracking-wide">{{ $order->production_no }}</span>
            </div>
            <div class="min-w-[15rem] flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-lg font-semibold">{{ $order->product->name }}</span>
                    @if ($order->productVariant)
                    <span class="inline-flex rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold ring-1 ring-white/30">{{ __('Size') }}: {{ $order->productVariant->label }}</span>
                    @endif
                    @if ($order->cutting)
                    <a href="{{ route('cuttings.show', $order->cutting) }}" class="inline-flex items-center gap-1 rounded-full bg-white/10 px-2.5 py-0.5 text-xs font-semibold ring-1 ring-white/20 hover:bg-white/20" title="{{ __('Part of cutting') }}">
                        {{ __('Part of cutting') }} <span class="font-mono">{{ $order->cutting->cutting_no }}</span>
                    </a>
                    @endif
                </div>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-brand-100">
                    <span>{{ $order->site->name }}</span>
                    <span>{{ __('Cut on') }} {{ $order->start_date->format('d M, Y') }}</span>
                    <span>{{ __('by') }} {{ $order->createdBy->name ?? '—' }}</span>
                </div>
            </div>

            @if ($seesCost && $order->cutting)
            <div class="flex items-center gap-3 rounded-xl bg-white/10 px-3 py-2 ring-1 ring-white/15">
                <div class="text-right">
                    <span class="block text-[10px] font-semibold uppercase tracking-wide text-brand-200">{{ __('Cost/pc') }}</span>
                    @if ($order->costPerPiece() !== null)
                    <span class="block text-lg font-bold leading-tight">{{ number_format($order->costPerPiece(), 2) }}</span>
                    @else
                    <span class="block text-sm font-bold leading-tight text-amber-300">{{ __('Not entered') }}</span>
                    <span class="block text-[10px] text-brand-200">{{ __('needed before Blister / Poly') }}</span>
                    @endif
                </div>
                <a href="{{ route('production-orders.costing.edit', $order) }}" @click.prevent="costing = true" class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-brand-900 hover:bg-brand-50">{{ __('Costing') }}</a>
            </div>
            @endif

            <div class="flex items-center gap-3">
                <div class="text-right">
                    <span class="block text-3xl font-bold leading-none">{{ $pct($current['stock']) }}%</span>
                    <span class="block text-[11px] text-brand-200">{{ __('finished') }}</span>
                </div>
                @if ($order->isOpen())
                    @can('production.approve')
                    <form method="POST" action="{{ route('production-orders.complete', $order) }}"
                          onsubmit="return confirm('{{ $inProcess > 0
                              ? __(':n pcs are still unfinished — completing writes their cost off as wastage. Continue?', ['n' => $qty($inProcess)])
                              : __('Mark this production as completed?') }}');">
                        @csrf
                        <button type="submit" class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-semibold text-white ring-1 ring-white/30 hover:bg-white/20">
                            {{ __('Complete Production') }}
                        </button>
                    </form>
                    @endcan
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/20 px-3 py-1 text-xs font-semibold text-emerald-200 ring-1 ring-emerald-300/40">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>{{ __('Completed') }} · {{ $order->completed_at->format('d M, Y') }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    @if ($seesCost && $order->cutting)
    <!-- Costing drawer -->
    <div x-show="costing" x-cloak class="fixed inset-0 z-50">
        <div class="absolute inset-0 bg-slate-900/40" @click="costing = false" x-show="costing" x-transition.opacity></div>
        <aside class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-slate-50 shadow-2xl"
               x-show="costing"
               x-transition:enter="transform transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transform transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                <div class="min-w-0">
                    <h3 class="font-bold text-brand-900">{{ __('Costing') }} · {{ $order->productVariant?->label ?? __('All pieces') }}</h3>
                    <p class="truncate text-xs text-slate-500">
                        <span class="font-mono">{{ $order->lot?->lot_no ?? $order->production_no }}</span>
                        · {{ $qty($cut) }} {{ __('pcs') }}
                    </p>
                </div>
                <button type="button" @click="costing = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Close') }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto px-4 pt-4">
                @include('admin.cuttings._costing-panel', [
                    'order' => $order,
                    'pcs' => $cut,
                    'locked' => $costingLocked,
                    'itemNames' => $itemNames,
                    'inDrawer' => true,
                    'back' => 'production',
                ])
            </div>
        </aside>
    </div>
    @endif

    <!-- Where the pieces are right now -->
    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="text-sm font-semibold text-slate-800">{{ __('Where the :n pcs are right now', ['n' => $qty($cut)]) }}</h3>
            @if ($inProcess > 0)
            <span class="text-xs text-slate-500">{{ $qty($inProcess) }} {{ __('pcs still in process') }}</span>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
            @foreach ($pipeline as $i => $step)
            <div class="relative rounded-xl px-4 py-3 ring-1 {{ $step['now'] > 0 ? $color[$step['key']]['soft'] : 'bg-slate-50 ring-slate-200' }}">
                @if ($i < 3)
                <svg class="absolute -right-3 top-1/2 z-10 hidden h-5 w-5 -translate-y-1/2 rounded-full bg-white p-0.5 text-slate-400 shadow ring-1 ring-slate-200 lg:block" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
                @endif
                <span class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide {{ $color[$step['key']]['text'] }}">
                    <span class="h-2 w-2 rounded-full {{ $color[$step['key']]['dot'] }}"></span>{{ $step['label'] }}
                </span>
                <div class="mt-1 flex items-baseline gap-1.5">
                    <span class="text-2xl font-bold text-slate-800">{{ $qty($step['now']) }}</span>
                    <span class="text-xs text-slate-500">{{ $unit }} {{ $step['nowLabel'] }}</span>
                </div>
                <span class="block text-[11px] text-slate-400">
                    @if ($step['total'] !== null)
                    {{ __('Total') }}: <b class="text-slate-600">{{ $qty($step['total']) }}</b> {{ $step['totalLabel'] }}
                    @else
                    {{ __('at :site', ['site' => $order->site->name]) }}
                    @endif
                </span>
            </div>
            @endforeach
        </div>

        @if ($cut > 0)
        <div class="mt-3 flex h-2 w-full overflow-hidden rounded-full bg-slate-100">
            <div class="bg-emerald-500" style="width: {{ $pct($current['stock']) }}%" title="{{ __('Finished') }}"></div>
            <div class="bg-violet-500" style="width: {{ $pct($current['finishing']) }}%" title="{{ __('At finishing') }}"></div>
            <div class="bg-sky-500" style="width: {{ $pct($current['sewing']) }}%" title="{{ __('At sewing') }}"></div>
            <div class="bg-amber-400" style="width: {{ $pct($current['cutting']) }}%" title="{{ __('At cutting') }}"></div>
        </div>
        @endif
    </div>

    @if ($order->isOpen())
    @can('production.create')
    <!-- Quick update -->
    <div>
        <h3 class="mb-2 text-sm font-semibold text-slate-800">{{ __('Update Progress') }}</h3>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach ($quick as $stage => [$label, $from])
            @php
                $waiting = (float) $available[$stage];
                $rate = $pieceRates[$stage] ?? null;
                $oldWorkers = old('stage') === $stage ? array_values(old('workers', [])) : [];
            @endphp
            <form method="POST" action="{{ route('production-orders.stages.store', $order) }}"
                  x-data="{
                      qty: @js(old('stage') === $stage ? old('quantity') : ''),
                      rate: {{ $rate !== null ? (float) $rate : 'null' }},
                      rows: @js($oldWorkers),
                      get split() { return this.rows.length > 0 },
                      get earned() { return this.rows.reduce((s, r) => s + (parseFloat(r.quantity) || 0), 0) * (this.rate || 0) },
                  }"
                  x-effect="if (split) qty = rows.reduce((s, r) => s + (parseFloat(r.quantity) || 0), 0) || ''"
                  class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 {{ $waiting <= 0 ? 'opacity-60' : '' }}">
                @csrf
                <input type="hidden" name="stage" value="{{ $stage }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                            <span class="h-2.5 w-2.5 rounded-full {{ $color[$stage]['dot'] }}"></span>{{ $label }}
                        </span>
                        <span class="block text-xs text-slate-400">{{ $from }}</span>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $waiting > 0 ? $color[$stage]['chip'] : 'bg-slate-50 text-slate-400 ring-slate-200' }}">
                        {{ $qty($waiting) }} {{ __('waiting') }}
                    </span>
                </div>

                <div class="mt-3 flex items-center gap-2">
                    <div class="flex flex-1 items-center overflow-hidden rounded-lg ring-1 ring-slate-300 focus-within:ring-2 focus-within:ring-accent-500">
                        <input type="number" name="quantity" step="1" min="1" max="{{ $waiting }}" x-model="qty" required @disabled($waiting <= 0)
                               :readonly="split" :class="split && 'bg-slate-50 text-slate-500'"
                               class="w-full border-0 py-2 text-right text-lg font-bold focus:ring-0" placeholder="0">
                        <span class="bg-slate-100 px-3 py-3 text-xs font-semibold text-slate-500">{{ __('pcs') }}</span>
                    </div>
                    <button type="button" x-show="!split" @click="qty = {{ $waiting }}" @disabled($waiting <= 0)
                            class="rounded-lg px-3 py-2.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 disabled:cursor-not-allowed">{{ __('All') }}</button>
                </div>
                @if (old('stage') === $stage)
                <x-input-error class="mt-2" :messages="$errors->get('quantity')" />
                @endif

                {{-- Piece-rate workers: their pieces make up the entry and earn pieces × rate. --}}
                @if ($workers->isNotEmpty() && $waiting > 0)
                <div class="mt-3 rounded-lg bg-slate-50 p-2.5 ring-1 ring-slate-200">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-600">
                            {{ __('Workers') }}
                            @if ($rate !== null)
                            <span class="font-normal text-slate-400">· {{ number_format($rate, 2) }} / {{ __('pc') }}</span>
                            @endif
                        </span>
                        @if ($rate !== null)
                        <button type="button" @click="rows.push({ employee_id: '', quantity: '' })"
                                class="text-xs font-semibold text-accent-700 hover:text-accent-800">+ {{ __('Worker') }}</button>
                        @endif
                    </div>
                    @if ($rate === null)
                    <p class="mt-1 text-xs text-slate-400">
                        {{ __('No piece rate set for this item at this stage.') }}
                        @can('hrm.edit')<a href="{{ route('piece-rates.index') }}" class="font-semibold text-accent-700 hover:underline">{{ __('Set rate') }}</a>@endcan
                    </p>
                    @endif
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="mt-2 flex items-center gap-1.5">
                            <select :name="'workers[' + i + '][employee_id]'" x-model="row.employee_id" required
                                    class="min-w-0 flex-1 rounded-lg border-slate-300 py-1.5 text-xs focus:border-accent-500 focus:ring-accent-500">
                                <option value="">{{ __('Select…') }}</option>
                                @foreach ($workers as $worker)
                                <option value="{{ $worker->id }}">{{ $worker->name }}</option>
                                @endforeach
                            </select>
                            <input type="number" :name="'workers[' + i + '][quantity]'" x-model="row.quantity" step="1" min="1" required
                                   class="w-20 rounded-lg border-slate-300 py-1.5 text-right text-xs focus:border-accent-500 focus:ring-accent-500" placeholder="{{ __('pcs') }}">
                            <button type="button" @click="rows.splice(i, 1)" class="text-slate-400 hover:text-rose-600">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </template>
                    <p x-show="split" x-cloak class="mt-2 text-right text-xs text-slate-500">
                        {{ __('Earned') }}: <b class="text-slate-700" x-text="earned.toFixed(2)"></b>
                    </p>
                    @if (old('stage') === $stage)
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'workers'))
                        <x-input-error class="mt-2" :messages="$messages" />
                        @endif
                    @endforeach
                    @endif
                </div>
                @endif

                <div class="mt-3 flex items-center gap-2">
                    <input type="date" name="entry_date" value="{{ now()->toDateString() }}" required
                           class="flex-1 rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                    <button type="submit" @disabled($waiting <= 0)
                            class="rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm disabled:cursor-not-allowed {{ $color[$stage]['btn'] }}">
                        {{ __('Save') }}
                    </button>
                </div>
            </form>
            @endforeach
        </div>
    </div>

    <!-- Extra: more cutting or material issue -->
    <details class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" @if (old('materials') || old('stage') === 'cutting') open @endif>
        <summary class="cursor-pointer select-none px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            {{ __('More: extra cutting or issue material (thread, poly bag…)') }}
        </summary>
        <div class="border-t border-slate-100 p-5"
             x-data="{ stage: @js(old('stage', 'cutting')) }">
            <div x-data="transferCart(@js(['itemOptions' => $materialOptions]))">
            <form method="POST" action="{{ route('production-orders.stages.store', $order) }}">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <div>
                        <x-input-label for="more_stage" :value="__('Stage')" />
                        <select id="more_stage" name="stage" x-model="stage"
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                            @foreach (\App\Models\ProductionOrder::STAGES as $key => $label)
                                <option value="{{ $key }}">{{ $key === 'cutting' ? __('Extra Cutting') : __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="more_quantity" :value="__('Pieces')" />
                        <x-text-input id="more_quantity" name="quantity" type="number" step="1" min="1" class="mt-1 block w-full" required />
                    </div>
                    <div>
                        <x-input-label for="more_date" :value="__('Date')" />
                        <x-text-input id="more_date" name="entry_date" type="date" class="mt-1 block w-full" :value="now()->toDateString()" required />
                    </div>
                    <div>
                        <x-input-label for="more_note" :value="__('Note')" />
                        <x-text-input id="more_note" name="note" type="text" class="mt-1 block w-full" />
                    </div>
                </div>

                <div class="relative mt-4 max-w-md" @click.outside="open = false">
                    <input type="text" x-model="query" @focus="open = true"
                           placeholder="{{ __('Add material in stock…') }}"
                           class="block w-full rounded-lg border-slate-300 text-sm focus:border-accent-500 focus:ring-accent-500">
                    <div x-show="open" x-cloak x-transition
                         class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl bg-white py-1.5 shadow-lg ring-1 ring-slate-200">
                        <template x-for="opt in filtered" :key="opt.id">
                            <div @click="addItem(opt)" class="flex cursor-pointer items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-slate-50">
                                <span x-text="opt.name" class="text-slate-700"></span>
                                <span class="shrink-0 text-xs text-slate-400" x-text="opt.balance + ' ' + (opt.unit || '')"></span>
                            </div>
                        </template>
                        <div x-show="filtered.length === 0" class="px-4 py-2 text-sm text-slate-400">{{ __('No matching material in stock.') }}</div>
                    </div>
                </div>

                <div class="mt-3 space-y-2">
                    <template x-for="(item, i) in items" :key="item.id">
                        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
                            <input type="hidden" :name="'materials[' + i + '][item]'" :value="item.id">
                            <span class="min-w-0 flex-1 truncate text-sm font-semibold text-slate-800" x-text="item.name"></span>
                            <span class="text-xs text-slate-500" x-text="'{{ __('stock') }}: ' + item.balance"></span>
                            <input type="number" step="0.01" min="0.01" :max="item.balance" :name="'materials[' + i + '][quantity]'" x-model.number="item.quantity" required
                                   class="w-24 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0">
                            <span class="w-10 text-xs text-slate-500" x-text="item.unit || ''"></span>
                            <button type="button" @click="removeItem(item.id)" class="text-slate-400 hover:text-rose-600">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </template>
                </div>
                @foreach ($errors->getMessages() as $key => $messages)
                    @if (str_starts_with($key, 'materials') || (old('materials') && $key === 'quantity'))
                    <x-input-error class="mt-2" :messages="$messages" />
                    @endif
                @endforeach

                <button type="submit" class="mt-4 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Save') }}</button>
            </form>
            </div>
        </div>
    </details>
    @endcan
    @endif

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-3 lg:col-span-2">
    <!-- Material used -->
            <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-100 px-4 py-2.5">
                    <h3 class="text-sm font-semibold text-slate-800">{{ __('Material Used') }}</h3>
                </div>
                <div class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <th class="px-4 py-2 font-semibold">{{ __('Item') }}</th>
                            <th class="px-4 py-2 font-semibold">{{ __('Used at') }}</th>
                            <th class="px-4 py-2 font-semibold text-right">{{ __('Quantity') }}</th>
                            @if ($seesCost)
                            <th class="px-4 py-2 font-semibold text-right">{{ __('Cost') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($materials as $m)
                        <tr>
                            <td class="px-4 py-2 font-semibold text-slate-800">{{ $m->product->name }}{{ $m->productVariant ? ' — '.$m->productVariant->label : '' }}</td>
                            <td class="px-4 py-2">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ring-1 {{ $color[$m->stage]['chip'] }}">{{ __(\App\Models\ProductionOrder::STAGES[$m->stage]) }}</span>
                            </td>
                            <td class="px-4 py-2 text-right text-slate-800">{{ $qty($m->quantity) }} {{ $m->product->stockUnit?->short_name }}</td>
                            @if ($seesCost)
                            <td class="px-4 py-2 text-right text-slate-600">{{ number_format((float) $m->quantity * (float) $m->unit_cost, 2) }}</td>
                            @endif
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-5 py-6 text-center text-slate-400">{{ __('No material recorded.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

        <!-- Outside work: embroidery, print... done by a third party -->
        @php
            $owErrors = $errors->outsideWork;
            $owOld = old('work_type') !== null;
        @endphp
        @if ($order->outsideWorks->isNotEmpty() || $order->isOpen())
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" x-data="{ addWork: {{ $owOld ? 'true' : 'false' }} }">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-2.5">
                <div>
                    <h3 class="text-sm font-semibold text-slate-800">{{ __('Outside Work (Embroidery, Print…)') }}</h3>
                    <p class="text-xs text-slate-400">{{ __('Work done by another party before finishing — its cost is added to the per-piece cost.') }}</p>
                </div>
                @if ($order->isOpen())
                @can('production.create')
                <button type="button" @click="addWork = ! addWork" x-show="! addWork"
                        class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold text-accent-700 ring-1 ring-accent-200 hover:bg-accent-50">+ {{ __('Add Outside Work') }}</button>
                @endcan
                @endif
            </div>
            @if ($order->outsideWorks->isNotEmpty())
            <div class="overflow-x-auto">
            <table class="w-full min-w-[620px] text-sm">
                <thead>
                    <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <th class="px-4 py-2 font-semibold">{{ __('Date') }}</th>
                        <th class="px-4 py-2 font-semibold">{{ __('Work') }}</th>
                        <th class="px-4 py-2 font-semibold">{{ __('Vendor') }}</th>
                        <th class="px-4 py-2 font-semibold text-right">{{ __('Pieces') }}</th>
                        <th class="px-4 py-2 font-semibold text-right">{{ __('Price / pc') }}</th>
                        <th class="px-4 py-2 font-semibold text-right">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->outsideWorks as $work)
                    <tr>
                        <td class="px-4 py-2 text-slate-600">{{ $work->entry_date->format('d M, Y') }}</td>
                        <td class="px-4 py-2 font-semibold text-slate-800">
                            {{ $work->work_type }}
                            @if ($work->note)<span class="block text-xs font-normal text-slate-400">{{ $work->note }}</span>@endif
                        </td>
                        <td class="px-4 py-2 text-slate-600">{{ $work->party->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right text-slate-800">{{ $work->quantity !== null ? $qty($work->quantity) : '—' }}</td>
                        <td class="px-4 py-2 text-right text-slate-600">{{ $work->unit_price !== null ? number_format($work->unit_price, 2) : '—' }}</td>
                        <td class="px-4 py-2 text-right font-semibold text-slate-800">{{ number_format($work->amount, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50">
                        <td colspan="5" class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Total') }}</td>
                        <td class="px-4 py-2 text-right font-bold text-slate-800">{{ number_format($outsideCost, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
            </div>
            @endif

            @if ($order->isOpen())
            @can('production.create')
            <form method="POST" action="{{ route('production-orders.outside-work.store', $order) }}"
                  x-data="{
                      qty: @js($owOld ? old('quantity') : ''),
                      price: @js($owOld ? old('unit_price') : ''),
                      amount: @js($owOld ? old('amount') : ''),
                      get byPrice() { return this.price !== '' && this.price !== null },
                      get total() { return this.byPrice ? ((parseFloat(this.qty) || 0) * (parseFloat(this.price) || 0)).toFixed(2) : this.amount },
                  }"
                  x-show="addWork" x-cloak
                  class="border-t border-slate-100 p-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <x-input-label for="ow_work_type" :value="__('Work')" />
                        <x-text-input id="ow_work_type" name="work_type" type="text" list="ow_work_types" class="mt-1 block w-full"
                                      :value="old('work_type')" placeholder="{{ __('Embroidery, Print…') }}" required />
                        <datalist id="ow_work_types">
                            @foreach (\App\Models\ProductionOutsideWork::WORK_TYPES as $type)
                            <option value="{{ $type }}">
                            @endforeach
                        </datalist>
                        <x-input-error class="mt-2" :messages="$owErrors->get('work_type')" />
                    </div>
                    <div class="lg:col-span-2">
                        <x-input-label for="party_id" :value="__('Vendor')" />
                        <div class="mt-1">
                            <x-searchable-select name="party_id" :options="$vendors" :selected="$owOld ? old('party_id') : null"
                                                 placeholder="{{ __('Select a supplier…') }}" />
                        </div>
                        <x-input-error class="mt-2" :messages="$owErrors->get('party_id')" />
                    </div>
                    <div>
                        <x-input-label for="ow_date" :value="__('Date')" />
                        <x-text-input id="ow_date" name="entry_date" type="date" class="mt-1 block w-full"
                                      :value="$owOld ? old('entry_date') : now()->toDateString()" required />
                        <x-input-error class="mt-2" :messages="$owErrors->get('entry_date')" />
                    </div>

                    <div>
                        <x-input-label for="ow_quantity" :value="__('Pieces')" />
                        <input id="ow_quantity" name="quantity" type="number" step="1" min="1" x-model="qty" :required="byPrice"
                               class="mt-1 block w-full rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0">
                        <x-input-error class="mt-2" :messages="$owErrors->get('quantity')" />
                    </div>
                    <div>
                        <x-input-label for="ow_unit_price" :value="__('Price / pc (optional)')" />
                        <input id="ow_unit_price" name="unit_price" type="number" step="0.01" min="0.01" x-model="price"
                               class="mt-1 block w-full rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0.00">
                        <x-input-error class="mt-2" :messages="$owErrors->get('unit_price')" />
                    </div>
                    <div>
                        <x-input-label for="ow_amount" :value="__('Total amount')" />
                        {{-- With a price the total is worked out (and recomputed on the server); otherwise it is typed in. --}}
                        <input id="ow_amount" type="number" step="0.01" min="0.01" :value="total" @input="amount = $event.target.value"
                               :readonly="byPrice" :required="!byPrice" :name="byPrice ? null : 'amount'"
                               :class="byPrice ? 'bg-slate-50 text-slate-500' : ''"
                               class="mt-1 block w-full rounded-lg border-slate-300 text-right text-sm font-semibold focus:border-accent-500 focus:ring-accent-500" placeholder="0.00">
                        <p class="mt-1 text-xs text-slate-400" x-show="byPrice" x-cloak>{{ __('Pieces × price') }}</p>
                        <x-input-error class="mt-2" :messages="$owErrors->get('amount')" />
                    </div>
                    <div>
                        <x-input-label for="ow_note" :value="__('Note')" />
                        <x-text-input id="ow_note" name="note" type="text" class="mt-1 block w-full" :value="$owOld ? old('note') : ''" />
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="submit" class="rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Add Outside Work') }}</button>
                    <button type="button" @click="addWork = false" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-500 hover:bg-slate-50">{{ __('Cancel') }}</button>
                    <span class="text-xs text-slate-400">{{ __('Owed to the vendor — pay it from Accounts → Payments.') }}</span>
                </div>
            </form>
            @endcan
            @endif
        </div>
        @endif
        </div>

        <div class="flex min-w-0 flex-col gap-3">
    <!-- Numbers -->
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <h3 class="mb-3 text-sm font-semibold text-slate-800">{{ $seesCost ? __('Cost') : __('Fabric use') }}</h3>
                <dl class="space-y-2 text-sm">
                    @if ($seesCost)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Material cost') }}</dt><dd class="font-semibold text-slate-800">{{ number_format($materialCost, 2) }}</dd></div>
                    @if ($cut > 0)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Material cost / pc') }}</dt><dd class="font-semibold text-slate-800">{{ number_format($materialCost / $cut, 2) }}</dd></div>
                    @endif
                    @if ($outsideCost > 0)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Outside work') }}</dt><dd class="font-semibold text-slate-800">{{ number_format($outsideCost, 2) }}</dd></div>
                    @if ($cut > 0)
                    <div class="flex justify-between border-t border-slate-100 pt-2"><dt class="text-slate-500">{{ __('Total cost / pc') }}</dt><dd class="font-semibold text-slate-800">{{ number_format(($materialCost + $outsideCost) / $cut, 2) }}</dd></div>
                    @endif
                    @endif
                    @endif
                    @php
                        $fabricUnits = $fabrics->map(fn ($m) => $m->product->stockUnit?->short_name)->filter()->unique();
                    @endphp
                    @if ($cut > 0 && $fabricUnits->count() === 1)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Fabric / pc') }}</dt><dd class="font-semibold text-slate-800">{{ number_format($fabrics->sum(fn ($m) => (float) $m->quantity) / $cut, 3) }} {{ $fabricUnits->first() }}</dd></div>
                    @endif
                    @if ($seesCost)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Still in process (WIP)') }}</dt><dd class="font-semibold text-slate-800">{{ number_format($wipValue, 2) }}</dd></div>
                    @if ((float) $order->wastage_value > 0)
                    <div class="flex justify-between"><dt class="text-rose-600">{{ __('Wastage written off') }}</dt><dd class="font-semibold text-rose-600">{{ number_format($order->wastage_value, 2) }}</dd></div>
                    @endif
                    @endif
                </dl>
                @if ($order->note)
                <p class="mt-4 border-t border-slate-100 pt-3 text-sm text-slate-600">{{ $order->note }}</p>
                @endif
            </div>

        <!-- History -->
        <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h3 class="mb-4 text-sm font-semibold text-slate-800">{{ __('History') }}</h3>
            <ol class="relative ml-2 border-l-2 border-slate-100">
                @foreach ($order->stageEntries as $entry)
                <li class="mb-3 ml-5 last:mb-0">
                    <span class="absolute -left-[9px] mt-1 h-4 w-4 rounded-full ring-4 ring-white {{ $color[$entry->stage]['dot'] }}"></span>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $color[$entry->stage]['chip'] }}">{{ __($entry->stage_label) }}</span>
                        <span class="text-sm font-bold text-slate-800">{{ $qty($entry->quantity) }} {{ $unit }}</span>
                        <span class="text-xs text-slate-400">{{ $entry->entry_date->format('d M, Y') }} · {{ $entry->createdBy->name ?? '—' }}</span>
                    </div>
                    @if ($entry->materials->isNotEmpty())
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach ($entry->materials as $m)
                        <span class="inline-flex rounded-md bg-slate-50 px-2 py-0.5 text-xs text-slate-600 ring-1 ring-slate-200">
                            {{ $m->product->name }}: {{ $qty($m->quantity) }} {{ $m->product->stockUnit?->short_name }}
                        </span>
                        @endforeach
                    </div>
                    @endif
                    @if ($entry->pieceWorks->isNotEmpty())
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach ($entry->pieceWorks as $work)
                        <span class="inline-flex rounded-md bg-sky-50 px-2 py-0.5 text-xs text-sky-700 ring-1 ring-sky-200">
                            {{ $work->employee->name }}: {{ $qty($work->quantity) }} {{ __('pcs') }} · {{ number_format($work->amount, 2) }}
                        </span>
                        @endforeach
                    </div>
                    @endif
                    @if ($entry->stage === \App\Models\ProductionOrder::FINAL_STAGE && $entry->unit_cost !== null)
                    <p class="mt-1 text-xs text-slate-500">{{ __('Added to stock at :cost / pc', ['cost' => number_format($entry->unit_cost, 2)]) }}</p>
                    @endif
                    @if ($entry->note)
                    <p class="mt-1 text-sm text-slate-500">{{ $entry->note }}</p>
                    @endif
                </li>
                @endforeach
            </ol>
        </div>
        </div>
    </div>
    </div>
</x-app-layout>
