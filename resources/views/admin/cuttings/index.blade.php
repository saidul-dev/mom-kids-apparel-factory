@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $stageColors = [
        'cutting' => 'bg-amber-400',
        'sewing' => 'bg-sky-500',
        'finishing' => 'bg-violet-500',
        'packing' => 'bg-emerald-500',
    ];
    $stageKeys = array_keys(\App\Models\ProductionOrder::STAGES);
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Cuttings') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Cuttings') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Every cutting with its sizes, lots and progress') }}</p>
            </div>
            @can('production.create')
            <a href="{{ route('cuttings.create') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('New Production') }}
            </a>
            @endcan
        </div>
    </x-slot>

    <form method="GET" action="{{ route('cuttings.index') }}" class="mb-3 flex flex-wrap items-center gap-2">
        <div class="w-48">
            <x-searchable-select name="site_id" :options="$sites" :selected="$siteId"
                                  placeholder="{{ __('All sites') }}" :auto-submit="true" />
        </div>
        <div class="relative min-w-[16rem] flex-1 sm:max-w-sm">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
            <input name="q" type="search" value="{{ $search }}" placeholder="{{ __('Search cutting no, lot no or item') }}"
                   class="w-full rounded-lg border-slate-300 py-2 pl-9 text-sm focus:border-accent-500 focus:ring-accent-500">
        </div>
    </form>

    <!-- Phones: one card per cutting -->
    <div class="space-y-2 md:hidden">
        @forelse ($cuttings as $cutting)
        @php
            $t = $totals[$cutting->id];
            $cut = $t['cutting'] ?: 1;
            $orders = $cutting->productionOrders
                ->sortBy(fn ($o) => ($o->productVariant?->attributeValues->min('sort_order') ?? 0) * 100000 + $o->id);
            $lotBase = $orders->first()?->lot?->base_no;
        @endphp
        <a href="{{ route('cuttings.show', $cutting) }}" class="block rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200 active:bg-slate-50">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <span class="font-mono text-sm font-bold text-brand-800">{{ $cutting->cutting_no }}</span>
                    <span class="block truncate font-semibold text-slate-800">{{ $cutting->product->name }}</span>
                    @if ($lotBase)
                    <span class="text-xs text-slate-500">{{ __('Lot no') }} <span class="font-mono font-semibold text-slate-700">{{ $lotBase }}</span></span>
                    @endif
                </div>
                <div class="shrink-0 text-right">
                    <span class="block text-lg font-bold text-slate-800">{{ $qty($t['cutting']) }}</span>
                    <span class="block text-[11px] text-slate-500">{{ __('pcs cut') }}</span>
                    <span class="block text-[11px] text-slate-400">{{ $cutting->cutting_date->format('d M') }}</span>
                </div>
            </div>
            <div class="mt-2 flex flex-wrap gap-1">
                @foreach ($orders as $order)
                <span class="whitespace-nowrap rounded-md bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-brand-100">{{ $order->productVariant?->label ?? __('All pieces') }}</span>
                @endforeach
            </div>
            <div class="mt-2 flex h-1.5 overflow-hidden rounded-full bg-slate-100">
                @foreach (['sewing', 'finishing', 'packing'] as $stage)
                @php
                    $next = $stageKeys[array_search($stage, $stageKeys) + 1] ?? null;
                    $at = $next ? $t[$stage] - $t[$next] : $t[$stage];
                @endphp
                <div class="{{ $stageColors[$stage] }}" style="width: {{ max(0, min(100, $at / $cut * 100)) }}%"></div>
                @endforeach
            </div>
            <div class="mt-1 grid grid-cols-4 text-center text-[11px] text-slate-500">
                @foreach (\App\Models\ProductionOrder::STAGES as $stage => $stageLabel)
                <span><b class="block text-xs text-slate-800">{{ $qty($t[$stage]) }}</b>{{ $stage === 'packing' ? __('Ready') : __($stageLabel) }}</span>
                @endforeach
            </div>
        </a>
        @empty
        <p class="rounded-2xl bg-white px-5 py-10 text-center text-slate-400 ring-1 ring-slate-200">{{ __('No cuttings yet.') }}</p>
        @endforelse
    </div>

    <div class="hidden overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 md:block">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-2.5 font-semibold">{{ __('Cutting No.') }}</th>
                    <th class="px-4 py-2.5 font-semibold">{{ __('Item') }}</th>
                    <th class="px-4 py-2.5 font-semibold">{{ __('Sizes') }}</th>
                    <th class="px-4 py-2.5 font-semibold text-right">{{ __('pcs cut') }}</th>
                    <th class="px-4 py-2.5 font-semibold">{{ __('Progress') }}</th>
                    <th class="px-4 py-2.5 font-semibold">{{ __('Fabric used') }}</th>
                    @if ($seesCost)
                    <th class="px-4 py-2.5 font-semibold">{{ __('Costing') }}</th>
                    @endif
                    <th class="px-4 py-2.5 font-semibold text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($cuttings as $cutting)
                @php
                    $t = $totals[$cutting->id];
                    $cut = $t['cutting'] ?: 1;
                    $orders = $cutting->productionOrders
                        ->sortBy(fn ($o) => ($o->productVariant?->attributeValues->min('sort_order') ?? 0) * 100000 + $o->id);
                    $lotBase = $orders->first()?->lot?->base_no;
                    $costed = $orders->filter(fn ($o) => $o->costLines->isNotEmpty())->count();
                    $done = $orders->every(fn ($o) => ! $o->isOpen());
                @endphp
                {{-- A click anywhere on the row opens the cutting; links and buttons inside keep their own job. --}}
                <tr class="cursor-pointer align-top hover:bg-slate-50" data-href="{{ route('cuttings.show', $cutting) }}"
                    @click="if (! $event.target.closest('a, button')) window.location = $el.dataset.href">
                    <td class="px-4 py-2.5 whitespace-nowrap">
                        <a href="{{ route('cuttings.show', $cutting) }}" class="font-mono font-bold text-brand-800 hover:underline">{{ $cutting->cutting_no }}</a>
                        <span class="block text-xs text-slate-500">{{ $cutting->cutting_date->format('d M, Y') }}</span>
                        <span class="block text-xs text-slate-400">{{ $cutting->site->name }}</span>
                    </td>
                    <td class="px-4 py-2.5">
                        <span class="block font-semibold text-slate-800">{{ $cutting->product->name }}</span>
                        @if ($lotBase)
                        <span class="whitespace-nowrap text-xs text-slate-500">{{ __('Lot no') }} <span class="font-mono font-semibold text-slate-700">{{ $lotBase }}</span></span>
                        @endif
                        @if ($done)
                        <span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ __('Completed') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5">
                        <div class="flex max-w-[14rem] flex-wrap gap-1">
                            @foreach ($orders as $order)
                            <span class="whitespace-nowrap rounded-md bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-brand-100"
                                  title="{{ $order->lot?->lot_no ?? $order->production_no }}">{{ $order->productVariant?->label ?? __('All pieces') }}</span>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-4 py-2.5 text-right font-semibold text-slate-800 tabular-nums">{{ $qty($t['cutting']) }}</td>
                    <td class="px-4 py-2.5">
                        <div class="w-80">
                            <div class="flex h-1.5 overflow-hidden rounded-full bg-slate-100">
                                @foreach (['sewing', 'finishing', 'packing'] as $stage)
                                @php
                                    $next = $stageKeys[array_search($stage, $stageKeys) + 1] ?? null;
                                    $at = $next ? $t[$stage] - $t[$next] : $t[$stage];
                                @endphp
                                <div class="{{ $stageColors[$stage] }}" style="width: {{ max(0, min(100, $at / $cut * 100)) }}%"></div>
                                @endforeach
                            </div>
                            <div class="mt-1 grid grid-cols-4 text-center text-[11px] text-slate-500">
                                @foreach (\App\Models\ProductionOrder::STAGES as $stage => $stageLabel)
                                <span class="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $stageColors[$stage] }}"></span>
                                    <b class="text-xs text-slate-800">{{ $qty($t[$stage]) }}</b>
                                    {{ $stage === 'packing' ? __('Ready') : __($stageLabel) }}
                                </span>
                                @endforeach
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-2.5 text-xs text-slate-600">
                        @foreach ($cutting->fabrics as $fabric)
                        <span class="block whitespace-nowrap">{{ $fabric->label }} · <b class="text-slate-800">{{ $qty($fabric->quantity) }}</b> {{ $fabric->product->stockUnit?->short_name }}</span>
                        @endforeach
                    </td>
                    @if ($seesCost)
                    <td class="px-4 py-2.5 text-xs whitespace-nowrap">
                        @if ($costed === $orders->count())
                        <span class="font-semibold text-emerald-700">{{ __('All sizes costed') }}</span>
                        @else
                        <span class="font-semibold text-amber-600">{{ __(':done of :all sizes costed', ['done' => $costed, 'all' => $orders->count()]) }}</span>
                        @endif
                    </td>
                    @endif
                    <td class="px-4 py-2.5 text-right">
                        <a href="{{ route('cuttings.show', $cutting) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-100">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                            {{ __('View') }}
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $seesCost ? 8 : 7 }}" class="px-5 py-10 text-center text-slate-400">{{ __('No cuttings yet.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="mt-4">{{ $cuttings->links() }}</div>
</x-app-layout>
