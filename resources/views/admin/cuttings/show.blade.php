@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $money = fn ($v) => number_format((float) $v, 2);
    $stageColors = [
        'cutting' => 'bg-amber-400',
        'sewing' => 'bg-sky-500',
        'finishing' => 'bg-violet-500',
        'packing' => 'bg-emerald-500',
    ];
    $canEdit = auth()->user()->can('production.create');
@endphp
<x-app-layout>
    <x-slot name="title">{{ $cutting->cutting_no }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ route('production-orders.index') }}" class="text-slate-400 hover:text-slate-600" title="{{ __('Back') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
            </a>
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Cutting') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Fabric, sizes, progress and costing of one cutting') }}</p>
            </div>
        </div>
    </x-slot>

    <!-- Header: one compact band -->
    <div class="mb-3 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-2xl bg-gradient-to-r from-brand-900 to-brand-700 px-4 py-3 text-white shadow-sm">
        <div>
            <span class="block text-[10px] font-semibold uppercase tracking-widest text-brand-200">{{ __('Cutting No.') }}</span>
            <span class="block font-mono text-xl font-bold leading-tight tracking-wide">{{ $cutting->cutting_no }}</span>
        </div>
        @if ($lotBase = $cutting->lot_base)
        <div>
            <span class="block text-[10px] font-semibold uppercase tracking-widest text-brand-200">{{ __('Lot no') }}</span>
            <span class="block font-mono text-base font-bold leading-tight">{{ $lotBase }}</span>
        </div>
        @endif
        <span class="text-base font-semibold">{{ $cutting->product->name }}</span>
        <div class="flex flex-wrap gap-1.5 text-sm">
            <span class="rounded-lg bg-white/10 px-2.5 py-1"><b>{{ $qty($totalPcs) }}</b> <span class="text-xs text-brand-200">{{ __('pcs cut') }}</span></span>
            <span class="rounded-lg bg-white/10 px-2.5 py-1"><b>{{ $lots->count() }}</b> <span class="text-xs text-brand-200">{{ __('sizes') }}</span></span>
            <span class="rounded-lg bg-white/10 px-2.5 py-1"><b>{{ $cutting->fabrics->count() }}</b> <span class="text-xs text-brand-200">{{ __('fabrics') }}</span></span>
        </div>
        <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-brand-100 lg:ml-auto">
            <span>{{ $cutting->site->name }}</span>
            <span>{{ $cutting->cutting_date->format('d M, Y') }}</span>
            <span>{{ __('by') }} {{ $cutting->createdBy->name ?? '—' }}</span>
        </div>
        @if ($cutting->note)
        <p class="w-full text-sm text-brand-100">{{ $cutting->note }}</p>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_320px]"
         x-data="{ costing: {{ old('_costing') && $lots->contains(fn ($l) => $l['order']->id === (int) old('_costing')) ? (int) old('_costing') : 'null' }} }"
         @keydown.escape.window="costing = null">
        <!-- Sizes: one row each -->
        <div>
            <h3 class="mb-1.5 px-1 text-sm font-semibold text-slate-700">{{ __('Sizes') }}</h3>
            <div class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                @foreach ($lots as $lot)
                @php
                    $order = $lot['order'];
                    $t = $lot['totals'];
                    $cut = $t['cutting'] ?: 1;
                    $label = $order->productVariant?->label ?? __('All pieces');
                    $sizeLot = $order->lot;
                @endphp
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2.5">
                    <!-- Design photo -->
                    <div class="shrink-0" x-data="{ busy: false }">
                        <form method="POST" action="{{ route('production-orders.design-image', $order) }}" enctype="multipart/form-data" x-ref="form">
                            @csrf
                            <div class="relative h-12 w-12">
                                @if ($order->design_image_url)
                                <a href="{{ $order->design_image_url }}" target="_blank" class="block h-12 w-12 overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    <img src="{{ $order->design_image_url }}" alt="" class="h-full w-full object-cover">
                                </a>
                                @endif
                                @if ($canEdit)
                                <label class="{{ $order->design_image_url ? 'absolute -bottom-1 -right-1 grid h-5 w-5 place-items-center rounded-full bg-white text-accent-600 shadow ring-1 ring-slate-200' : 'grid h-12 w-12 place-items-center rounded-lg border-2 border-dashed border-slate-300 text-center text-[9px] font-semibold leading-tight text-slate-400 hover:border-accent-400 hover:text-accent-700' }} cursor-pointer"
                                       title="{{ $order->design_image_url ? __('Change') : __('+ Design photo') }}">
                                    <span x-show="!busy">
                                        @if ($order->design_image_url)
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                        @else
                                        <svg class="mx-auto h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-label="{{ __('+ Design photo') }}"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z"/></svg>
                                        @endif
                                    </span>
                                    <span x-show="busy" x-cloak class="text-[9px]">…</span>
                                    <input type="file" name="image" accept="image/*" data-compress="100" class="hidden"
                                           @change="busy = true; $refs.form.requestSubmit()">
                                </label>
                                @elseif (! $order->design_image_url)
                                <span class="block h-12 w-12 rounded-lg bg-slate-100"></span>
                                @endif
                            </div>
                        </form>
                    </div>

                    <!-- Size, lot no, pieces -->
                    <div class="min-w-[11rem]">
                        <div class="flex items-center gap-2">
                            <span class="text-base font-bold text-slate-800">{{ $label }}</span>
                            <span class="text-xs text-slate-500">{{ $qty($t['cutting']) }} {{ __('pcs cut') }}</span>
                            @if (! $order->isOpen())
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ __('Completed') }}</span>
                            @endif
                        </div>
                        <span class="mt-0.5 inline-flex items-center gap-1.5 rounded-md bg-brand-50 px-1.5 py-0.5 text-[11px] ring-1 ring-brand-100">
                            <span class="font-semibold uppercase tracking-wide text-brand-400">{{ __('Lot no') }}</span>
                            @if ($sizeLot)
                            <a href="{{ route('lots.show', $sizeLot) }}" class="font-mono font-bold text-brand-800 hover:underline">{{ $sizeLot->lot_no }}</a>
                            @else
                            <span class="font-mono font-bold text-brand-800">{{ $order->production_no }}</span>
                            @endif
                        </span>
                    </div>

                    <!-- Progress through the stages -->
                    <div class="min-w-[15rem] flex-1">
                        <div class="flex h-1.5 overflow-hidden rounded-full bg-slate-100">
                            @foreach (['sewing', 'finishing', 'packing'] as $stage)
                            @php $done = $stage === 'packing' ? $t['packing'] : $t[$stage] - $t[array_keys(\App\Models\ProductionOrder::STAGES)[array_search($stage, array_keys(\App\Models\ProductionOrder::STAGES)) + 1]]; @endphp
                            <div class="{{ $stageColors[$stage] }}" style="width: {{ max(0, min(100, $done / $cut * 100)) }}%"></div>
                            @endforeach
                        </div>
                        <div class="mt-1 grid grid-cols-4 text-center text-[11px] text-slate-500">
                            @foreach (\App\Models\ProductionOrder::STAGES as $stage => $stageLabel)
                            <span class="inline-flex items-center justify-center gap-1">
                                <span class="h-1.5 w-1.5 rounded-full {{ $stageColors[$stage] }}"></span>
                                <b class="text-xs text-slate-800">{{ $qty($t[$stage]) }}</b>
                                {{ $stage === 'packing' ? __('Ready') : __($stageLabel) }}
                            </span>
                            @endforeach
                        </div>
                    </div>

                    <!-- Costing and actions -->
                    <div class="flex items-center gap-2">
                        @if ($seesCost)
                        <span class="text-xs whitespace-nowrap">
                            @if ($lot['costPerPiece'] !== null)
                            <span class="text-slate-500">{{ __('Cost/pc') }}</span>
                            <b class="text-slate-800">{{ $money($lot['costPerPiece']) }}</b>
                            @if ($lot['locked'])
                            <svg class="inline h-3 w-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-label="{{ __('locked') }}"><title>{{ __('locked') }}</title><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
                            @endif
                            @else
                            <span class="font-semibold text-amber-600">{{ __('No costing yet') }}</span>
                            @endif
                        </span>
                        <a href="{{ route('production-orders.costing.edit', $order) }}" @click.prevent="costing = {{ $order->id }}"
                           class="whitespace-nowrap rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100">
                            {{ $lot['locked'] ? __('View Costing') : __('Costing') }}
                        </a>
                        @endif
                        <a href="{{ route('production-orders.show', $order) }}"
                           class="whitespace-nowrap rounded-lg bg-brand-800 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">
                            {{ __('Update progress') }}
                        </a>
                    </div>
                </div>
                @endforeach
            </div>

            @if ($seesCost)
            <!-- Costing drawers, one per size -->
            @foreach ($lots as $lot)
            @php
                $order = $lot['order'];
            @endphp
            <div x-show="costing === {{ $order->id }}" x-cloak class="fixed inset-0 z-50">
                <div class="absolute inset-0 bg-slate-900/40" @click="costing = null"
                     x-show="costing === {{ $order->id }}" x-transition.opacity></div>
                <aside class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-slate-50 shadow-2xl"
                       x-show="costing === {{ $order->id }}"
                       x-transition:enter="transform transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                       x-transition:leave="transform transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
                        <div class="min-w-0">
                            <h3 class="font-bold text-brand-900">{{ __('Costing') }} · {{ $order->productVariant?->label ?? __('All pieces') }}</h3>
                            <p class="truncate text-xs text-slate-500">
                                <span class="font-mono">{{ $order->lot?->lot_no ?? $order->production_no }}</span>
                                · {{ $qty($lot['totals']['cutting']) }} {{ __('pcs') }}
                            </p>
                        </div>
                        <button type="button" @click="costing = null" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="{{ __('Close') }}">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-y-auto px-4 pt-4">
                        @include('admin.cuttings._costing-panel', [
                            'order' => $order,
                            'pcs' => $lot['totals']['cutting'],
                            'locked' => $lot['locked'],
                            'itemNames' => $itemNames,
                            'inDrawer' => true,
                        ])
                    </div>
                </aside>
            </div>
            @endforeach
            @endif
        </div>

        <!-- Fabric -->
        <div>
            <h3 class="mb-1.5 px-1 text-sm font-semibold text-slate-700">{{ __('Fabric used') }}</h3>
            <div class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                @foreach ($cutting->fabrics as $fabric)
                <div class="flex items-center gap-3 px-3 py-2.5" x-data="{ busy: false }">
                    <div class="shrink-0">
                        @if ($fabric->image_url)
                        <a href="{{ $fabric->image_url }}" target="_blank" class="block h-11 w-11 overflow-hidden rounded-lg ring-1 ring-slate-200">
                            <img src="{{ $fabric->image_url }}" alt="" class="h-full w-full object-cover">
                        </a>
                        @else
                        <span class="grid h-11 w-11 place-items-center rounded-lg bg-slate-100 text-slate-300">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z"/></svg>
                        </span>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-slate-800">{{ $fabric->label }}</span>
                        <span class="block text-xs text-slate-500">{{ $qty($fabric->quantity) }} {{ $fabric->product->stockUnit?->short_name }}
                            @if ($seesCost && $fabric->unit_cost)
                            · {{ $money($fabric->quantity * $fabric->unit_cost) }}
                            @endif
                        </span>
                        @if ($canEdit)
                        <div class="flex items-center gap-3">
                            <form method="POST" action="{{ route('cuttings.fabrics.image', [$cutting, $fabric]) }}" enctype="multipart/form-data" x-ref="photo">
                                @csrf
                                <label class="cursor-pointer text-xs font-semibold text-accent-600 hover:text-accent-800">
                                    <span x-show="!busy">{{ $fabric->image_url ? __('Change photo') : __('+ Add photo') }}</span>
                                    <span x-show="busy" x-cloak>{{ __('Saving…') }}</span>
                                    <input type="file" name="image" accept="image/*" data-compress="100" class="hidden"
                                           @change="busy = true; $refs.photo.requestSubmit()">
                                </label>
                            </form>
                            @if ($fabric->image_url)
                            <form method="POST" action="{{ route('cuttings.fabrics.image', [$cutting, $fabric]) }}" onsubmit="return confirm('{{ __('Remove this photo?') }}')">
                                @csrf
                                <input type="hidden" name="remove" value="1">
                                <button class="text-xs text-slate-400 hover:text-rose-600">{{ __('Remove') }}</button>
                            </form>
                            @endif
                        </div>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
