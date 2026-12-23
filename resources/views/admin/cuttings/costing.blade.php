@php
    $label = $order->productVariant?->label ?? __('All pieces');
    $back = $order->cutting_id ? route('cuttings.show', $order->cutting_id) : route('production-orders.show', $order);
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Costing') }} · {{ $order->production_no }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ $back }}" class="text-slate-400 hover:text-slate-600" title="{{ __('Back') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
            </a>
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Costing') }} · {{ $label }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ $order->product->name }} · {{ $order->cutting?->cutting_no ?? $order->production_no }} · {{ $qty($pcs) }} {{ __('pcs') }}</p>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-2xl">
        @include('admin.cuttings._costing-panel', ['inDrawer' => false])
    </div>
</x-app-layout>
