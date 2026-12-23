@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $unit = $lot->product->stockUnit?->short_name ?? __('pcs');
@endphp
<x-app-layout>
    <x-slot name="title">{{ $lot->lot_no }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a href="{{ route('lots.index') }}" class="text-slate-400 hover:text-slate-600" title="{{ __('Back') }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
                </a>
                <div>
                    <h2 class="font-mono text-2xl font-bold text-brand-900">{{ $lot->lot_no }}</h2>
                    <p class="text-sm text-slate-500 mt-0.5">{{ $lot->product->name }}@if ($lot->size_label) · {{ $lot->size_label }}@endif · {{ __(ucfirst($lot->source)) }}</p>
                </div>
            </div>
            <a href="{{ route('products.barcode', ['lot' => $lot->id]) }}"
               class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                {{ __('Print Label') }}
            </a>
        </div>
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <dl class="space-y-3 text-sm">
                    @if ($seesCost)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Cost / pc') }}</dt><dd class="font-semibold">{{ $lot->unit_cost !== null ? number_format($lot->unit_cost, 2) : '—' }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Wholesale price / pc') }}</dt><dd class="font-semibold">{{ $lot->price !== null ? number_format($lot->price, 2) : '—' }}</dd></div>
                    @if ($lot->productionOrder)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Production') }}</dt>
                        <dd><a class="font-mono text-accent-700 hover:underline" href="{{ $lot->productionOrder->cutting_id ? route('cuttings.show', $lot->productionOrder->cutting_id) : route('production-orders.show', $lot->productionOrder) }}">{{ $lot->base_no }}</a></dd></div>
                    @endif
                </dl>

                @can('production.approve')
                <form method="POST" action="{{ route('lots.update', $lot) }}" class="mt-4 border-t border-slate-100 pt-4">
                    @csrf
                    @method('PATCH')
                    <x-input-label for="price" :value="__('Wholesale price / pc')" />
                    <div class="mt-1 flex gap-2">
                        <input id="price" name="price" type="number" step="0.01" min="0" value="{{ old('price', $lot->price !== null ? (float) $lot->price : '') }}"
                               class="w-32 rounded-lg border-slate-300 text-right text-sm focus:border-accent-500 focus:ring-accent-500" placeholder="0.00">
                        <button type="submit" class="rounded-lg bg-accent-600 px-3 py-2 text-sm font-semibold text-white hover:bg-accent-700">{{ __('Save Price') }}</button>
                    </div>
                    <x-input-error class="mt-1" :messages="$errors->get('price')" />
                </form>
                @endcan
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <h3 class="mb-3 font-semibold text-slate-800">{{ __('In stock') }}</h3>
                @forelse ($stock as $row)
                <div class="flex justify-between py-1 text-sm">
                    <span class="text-slate-600">{{ $row['site']->name }}</span>
                    <b class="tabular-nums">{{ $qty($row['balance']) }} {{ $unit }}</b>
                </div>
                @empty
                <p class="text-sm text-slate-400">{{ __('Nothing in stock yet.') }}</p>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-2 rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-3"><h3 class="font-semibold text-slate-800">{{ __('Movements') }}</h3></div>
            <div class="overflow-x-auto">
            <table class="w-full min-w-[560px] text-sm">
                <thead>
                    <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <th class="px-5 py-2 font-semibold">{{ __('Date') }}</th>
                        <th class="px-5 py-2 font-semibold">{{ __('Type') }}</th>
                        <th class="px-5 py-2 font-semibold">{{ __('Site') }}</th>
                        <th class="px-5 py-2 font-semibold text-right">{{ __('Quantity') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($movements as $m)
                    <tr>
                        <td class="px-5 py-2 text-slate-600">{{ $m->moved_at?->format('d M Y') }}</td>
                        <td class="px-5 py-2 text-slate-700">{{ __(ucwords(str_replace('_', ' ', $m->type))) }}</td>
                        <td class="px-5 py-2 text-slate-600">{{ $m->site?->name }}</td>
                        <td class="px-5 py-2 text-right tabular-nums font-semibold {{ $m->direction === 'in' ? 'text-emerald-700' : 'text-rose-600' }}">{{ $m->direction === 'in' ? '+' : '−' }}{{ $qty($m->quantity) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-slate-400">{{ __('No movements yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </div>
</x-app-layout>
