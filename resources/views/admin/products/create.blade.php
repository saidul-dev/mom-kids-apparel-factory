@php
    $heading = match (old('type', request('type'))) {
        'finished_good' => __('Add Garment'),
        'raw_material' => __('Add Fabric / Accessory'),
        default => __('Add Item'),
    };
@endphp
<x-app-layout>
    <x-slot name="title">{{ $heading }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ $heading }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('Product master data — stock levels are tracked per site separately') }}</p>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data">
        @csrf
        @include('admin.products._form')
    </form>
</x-app-layout>
