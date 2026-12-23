@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Lots') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('Lots') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Every production lot of a garment, with its own cost, wholesale price and stock.') }}</p>
        </div>
    </x-slot>

    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 mb-6">
        <form method="GET" action="{{ route('lots.index') }}" class="flex items-end gap-3">
            <div class="w-full max-w-sm">
                <x-input-label for="q" :value="__('Search')" />
                <x-text-input id="q" name="q" type="text" class="mt-1 block w-full font-mono" :value="$q" placeholder="{{ __('Lot no or item…') }}" />
            </div>
            <button type="submit" class="rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Search') }}</button>
        </form>
    </div>

    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-3 font-semibold">{{ __('Lot') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Item') }}</th>
                    @if ($seesCost)
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Cost / pc') }}</th>
                    @endif
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Wholesale price / pc') }}</th>
                    @foreach ($sites as $site)
                    <th class="px-5 py-3 font-semibold text-right">{{ $site->name }}</th>
                    @endforeach
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($lots as $lot)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3">
                        <a href="{{ route('lots.show', $lot) }}" class="whitespace-nowrap font-mono font-semibold text-accent-700 hover:underline">{{ $lot->lot_no }}</a>
                        <span class="block text-[11px] text-slate-400">{{ __(ucfirst($lot->source)) }}</span>
                    </td>
                    <td class="px-5 py-3 text-slate-700">
                        {{ $lot->product->name }}
                        @if ($lot->size_label)<span class="ml-1 whitespace-nowrap rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">{{ $lot->size_label }}</span>@endif
                    </td>
                    @if ($seesCost)
                    <td class="px-5 py-3 text-right tabular-nums text-slate-600">{{ $lot->unit_cost !== null ? number_format($lot->unit_cost, 2) : '—' }}</td>
                    @endif
                    <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-800">{{ $lot->price !== null ? number_format($lot->price, 2) : '—' }}</td>
                    @foreach ($sites as $site)
                    @php $b = $stock[$lot->id][$site->id] ?? 0; @endphp
                    <td class="px-5 py-3 text-right tabular-nums {{ $b > 0 ? 'text-slate-800' : 'text-slate-300' }}">{{ $qty($b) }}</td>
                    @endforeach
                    <td class="px-5 py-3 text-right">
                        <a href="{{ route('products.barcode', ['lot' => $lot->id]) }}" class="text-xs font-semibold text-accent-600 hover:text-accent-800">{{ __('Label') }}</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="{{ 5 + $sites->count() }}" class="px-5 py-10 text-center text-slate-400">{{ __('No lots yet — they are made at cutting and opening quantity.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="mt-4">{{ $lots->links() }}</div>
</x-app-layout>
