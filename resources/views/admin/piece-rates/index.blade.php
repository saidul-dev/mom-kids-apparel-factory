<x-app-layout>
    <x-slot name="title">{{ __('Piece Rates') }}</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-bold text-brand-900">{{ __('Piece Rates') }}</h2>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('What a piece-rate worker earns per piece, by item and stage. Leave a cell blank if that stage isn\'t paid by the piece.') }}</p>
            <p class="text-sm text-slate-500">{{ __('A size whose rate differs gets its own rate; a blank size is paid at the item\'s rate.') }}</p>
        </div>
    </x-slot>

    <form method="POST" action="{{ route('piece-rates.update') }}">
        @csrf
        @method('PUT')
        <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <th class="px-5 py-3 font-semibold">{{ __('Item') }}</th>
                        @foreach (\App\Models\PieceRate::STAGES as $stage)
                        <th class="px-5 py-3 font-semibold text-right">{{ __(\App\Models\ProductionOrder::STAGES[$stage]) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($products as $product)
                    <tr class="bg-slate-50/60 hover:bg-slate-50">
                        <td class="px-5 py-2.5">
                            <span class="block font-semibold text-slate-800">{{ $product->name }}</span>
                            <span class="block text-xs text-slate-400">{{ $product->sku }}@if ($product->variants->isNotEmpty()) · {{ __('All sizes') }}@endif</span>
                        </td>
                        @foreach (\App\Models\PieceRate::STAGES as $stage)
                        <td class="px-5 py-2.5 text-right">
                            <input type="number" step="0.01" min="0" name="rates[{{ $product->id }}][{{ $stage }}]"
                                   value="{{ old("rates.{$product->id}.{$stage}", $rates[$product->id][$stage] ?? '') }}"
                                   @cannot('hrm.edit') disabled @endcannot
                                   class="w-28 rounded-lg border-slate-300 text-right text-sm font-semibold focus:border-accent-500 focus:ring-accent-500" placeholder="—">
                        </td>
                        @endforeach
                    </tr>
                    @foreach ($product->variants as $variant)
                    <tr class="hover:bg-slate-50">
                        <td class="py-1.5 pl-10 pr-5">
                            <span class="rounded-md bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-brand-100">{{ $variant->label }}</span>
                        </td>
                        @foreach (\App\Models\PieceRate::STAGES as $stage)
                        @php
                            $itemRate = $rates[$product->id][$stage] ?? null;
                        @endphp
                        <td class="px-5 py-1.5 text-right">
                            <input type="number" step="0.01" min="0" name="size_rates[{{ $variant->id }}][{{ $stage }}]"
                                   value="{{ old("size_rates.{$variant->id}.{$stage}", $sizeRates[$variant->id][$stage] ?? '') }}"
                                   @cannot('hrm.edit') disabled @endcannot
                                   title="{{ __('Blank = item rate') }}"
                                   class="w-28 rounded-lg border-slate-200 py-1.5 text-right text-sm focus:border-accent-500 focus:ring-accent-500"
                                   placeholder="{{ $itemRate !== null ? number_format((float) $itemRate, 2) : '—' }}">
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                    @empty
                    <tr><td colspan="4" class="px-5 py-10 text-center text-slate-400">{{ __('No finished items yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
        <x-input-error class="mt-2" :messages="$errors->get('rates.*')" />

        @can('hrm.edit')
        @if ($products->isNotEmpty())
        <div class="mt-4 flex justify-end">
            <x-primary-button>{{ __('Save Rates') }}</x-primary-button>
        </div>
        @endif
        @endcan
    </form>
</x-app-layout>
