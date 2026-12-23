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

    <!-- Header -->
    <div class="mb-4 rounded-2xl bg-gradient-to-r from-brand-900 to-brand-700 p-5 text-white shadow-sm sm:p-6">
        <span class="block text-[11px] font-semibold uppercase tracking-widest text-brand-200">{{ __('Cutting No.') }}</span>
        <span class="block font-mono text-2xl font-bold tracking-wide sm:text-3xl">{{ $cutting->cutting_no }}</span>
        <span class="mt-2 block text-lg font-semibold">{{ $cutting->product->name }}</span>
        <div class="mt-3 grid grid-cols-3 gap-2 text-center">
            <div class="rounded-xl bg-white/10 px-2 py-2">
                <span class="block text-xl font-bold">{{ $qty($totalPcs) }}</span>
                <span class="block text-[11px] text-brand-200">{{ __('pcs cut') }}</span>
            </div>
            <div class="rounded-xl bg-white/10 px-2 py-2">
                <span class="block text-xl font-bold">{{ $lots->count() }}</span>
                <span class="block text-[11px] text-brand-200">{{ __('sizes') }}</span>
            </div>
            <div class="rounded-xl bg-white/10 px-2 py-2">
                <span class="block text-xl font-bold">{{ $cutting->fabrics->count() }}</span>
                <span class="block text-[11px] text-brand-200">{{ __('fabrics') }}</span>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-brand-100">
            <span>{{ $cutting->site->name }}</span>
            <span>{{ $cutting->cutting_date->format('d M, Y') }}</span>
            <span>{{ __('by') }} {{ $cutting->createdBy->name ?? '—' }}</span>
        </div>
        @if ($cutting->note)
        <p class="mt-2 text-sm text-brand-100">{{ $cutting->note }}</p>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <!-- Sizes -->
        <div class="space-y-3 lg:col-span-2">
            <h3 class="px-1 text-base font-semibold text-slate-800">{{ __('Sizes') }}</h3>
            @foreach ($lots as $lot)
            @php
                $order = $lot['order'];
                $t = $lot['totals'];
                $cut = $t['cutting'] ?: 1;
                $label = $order->productVariant?->label ?? __('All pieces');
            @endphp
            <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="flex gap-3 p-4">
                    <!-- Design photo -->
                    <div class="shrink-0" x-data="{ busy: false }">
                        @if ($order->design_image_url)
                        <a href="{{ $order->design_image_url }}" target="_blank" class="block h-20 w-20 overflow-hidden rounded-xl ring-1 ring-slate-200">
                            <img src="{{ $order->design_image_url }}" alt="" class="h-full w-full object-cover">
                        </a>
                        @endif
                        @if ($canEdit)
                        <form method="POST" action="{{ route('production-orders.design-image', $order) }}" enctype="multipart/form-data" x-ref="form">
                            @csrf
                            <label class="{{ $order->design_image_url ? 'mt-1 block text-center text-[11px] font-semibold text-accent-600' : 'grid h-20 w-20 place-items-center rounded-xl border-2 border-dashed border-slate-300 text-center text-[11px] font-semibold leading-tight text-slate-400 hover:border-accent-400 hover:text-accent-700' }} cursor-pointer">
                                <span x-show="!busy">{{ $order->design_image_url ? __('Change') : __('+ Design photo') }}</span>
                                <span x-show="busy" x-cloak>{{ __('Saving…') }}</span>
                                <input type="file" name="image" accept="image/*" data-compress="100" class="hidden"
                                       @change="busy = true; $refs.form.requestSubmit()">
                            </label>
                        </form>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="block text-xl font-bold text-slate-800">{{ $label }}</span>
                                <span class="block text-sm text-slate-500">{{ $qty($t['cutting']) }} {{ __('pcs cut') }}</span>
                                {{-- This size's own lot — what its label carries and sales scan. --}}
                                @php
                                    $sizeLot = $order->lot;
                                @endphp
                                <span class="mt-1.5 inline-flex items-center gap-1.5 rounded-md bg-brand-50 px-2 py-0.5 text-xs ring-1 ring-brand-100">
                                    <span class="font-semibold uppercase tracking-wide text-brand-400">{{ __('Lot no') }}</span>
                                    @if ($sizeLot)
                                    <a href="{{ route('lots.show', $sizeLot) }}" class="font-mono font-bold text-brand-800 hover:underline">{{ $sizeLot->lot_no }}</a>
                                    @else
                                    <span class="font-mono font-bold text-brand-800">{{ $order->production_no }}</span>
                                    @endif
                                </span>
                            </div>
                            @if (! $order->isOpen())
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ __('Completed') }}</span>
                            @endif
                        </div>

                        <!-- Progress through the stages -->
                        <div class="mt-3 flex h-2 overflow-hidden rounded-full bg-slate-100">
                            @foreach (['sewing', 'finishing', 'packing'] as $stage)
                            @php $done = $stage === 'packing' ? $t['packing'] : $t[$stage] - $t[array_keys(\App\Models\ProductionOrder::STAGES)[array_search($stage, array_keys(\App\Models\ProductionOrder::STAGES)) + 1]]; @endphp
                            <div class="{{ $stageColors[$stage] }}" style="width: {{ max(0, min(100, $done / $cut * 100)) }}%"></div>
                            @endforeach
                        </div>
                        <div class="mt-2 grid grid-cols-4 gap-1 text-center text-[11px]">
                            @foreach (\App\Models\ProductionOrder::STAGES as $stage => $stageLabel)
                            <div>
                                <span class="mx-auto mb-0.5 block h-1.5 w-1.5 rounded-full {{ $stageColors[$stage] }}"></span>
                                <b class="block text-sm text-slate-800">{{ $qty($t[$stage]) }}</b>
                                <span class="text-slate-500">{{ $stage === 'packing' ? __('Ready') : __($stageLabel) }}</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 bg-slate-50 px-4 py-3">
                    @if ($seesCost)
                    <div class="mr-auto text-sm">
                        @if ($lot['costPerPiece'] !== null)
                        <span class="text-slate-500">{{ __('Cost/pc') }}</span>
                        <b class="text-slate-800">{{ $money($lot['costPerPiece']) }}</b>
                        @if ($lot['locked'])
                        <span class="ml-1 inline-flex items-center gap-1 text-xs text-slate-400">
                            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>{{ __('locked') }}
                        </span>
                        @endif
                        @else
                        <span class="font-semibold text-amber-600">{{ __('No costing yet') }}</span>
                        @endif
                    </div>
                    <a href="{{ route('production-orders.costing.edit', $order) }}"
                       class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100">
                        {{ $lot['locked'] ? __('View Costing') : __('Costing') }}
                    </a>
                    @else
                    <span class="mr-auto"></span>
                    @endif
                    <a href="{{ route('production-orders.show', $order) }}"
                       class="rounded-lg bg-brand-800 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                        {{ __('Update progress') }}
                    </a>
                </div>
            </div>
            @endforeach
        </div>

        <!-- Fabric -->
        <div class="space-y-3">
            <h3 class="px-1 text-base font-semibold text-slate-800">{{ __('Fabric used') }}</h3>
            <div class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                @foreach ($cutting->fabrics as $fabric)
                <div class="flex gap-3 p-4" x-data="{ busy: false }">
                    <div class="shrink-0">
                        @if ($fabric->image_url)
                        <a href="{{ $fabric->image_url }}" target="_blank" class="block h-16 w-16 overflow-hidden rounded-xl ring-1 ring-slate-200">
                            <img src="{{ $fabric->image_url }}" alt="" class="h-full w-full object-cover">
                        </a>
                        @else
                        <span class="grid h-16 w-16 place-items-center rounded-xl bg-slate-100 text-slate-300">
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z"/></svg>
                        </span>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <span class="block font-semibold text-slate-800">{{ $fabric->label }}</span>
                        <span class="block text-sm text-slate-500">{{ $qty($fabric->quantity) }} {{ $fabric->product->stockUnit?->short_name }}
                            @if ($seesCost && $fabric->unit_cost)
                            · {{ $money($fabric->quantity * $fabric->unit_cost) }}
                            @endif
                        </span>
                        @if ($canEdit)
                        <div class="mt-2 flex items-center gap-3">
                            <form method="POST" action="{{ route('cuttings.fabrics.image', [$cutting, $fabric]) }}" enctype="multipart/form-data" x-ref="photo">
                                @csrf
                                <label class="cursor-pointer text-sm font-semibold text-accent-600 hover:text-accent-800">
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
                                <button class="text-sm text-slate-400 hover:text-rose-600">{{ __('Remove') }}</button>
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
