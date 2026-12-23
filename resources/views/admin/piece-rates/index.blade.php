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
        @if ($products->contains(fn ($p) => $p->variants->isNotEmpty()))
        <div class="mb-2 flex justify-end gap-2 text-xs font-semibold">
            <button type="button" @click="$dispatch('rates-fold', true)" class="rounded-lg px-2.5 py-1.5 text-brand-700 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Expand all') }}</button>
            <button type="button" @click="$dispatch('rates-fold', false)" class="rounded-lg px-2.5 py-1.5 text-brand-700 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Collapse all') }}</button>
        </div>
        @endif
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
                @forelse ($products as $product)
                @php
                    // Sizes with a rate of their own: the item opens on them,
                    // as it does after a failed save, so nothing set is hidden.
                    $ownRates = $product->variants->filter(fn ($v) => ! empty($sizeRates[$v->id] ?? []))->count();
                    $open = $ownRates > 0 || $product->variants->contains(fn ($v) => $errors->has("size_rates.{$v->id}.*"));
                @endphp
                <tbody class="divide-y divide-slate-100 border-b border-slate-100" data-item="{{ $product->id }}" x-data="{ open: {{ $open ? 'true' : 'false' }} }" @rates-fold.window="open = $event.detail">
                    <tr class="bg-slate-50/60 hover:bg-slate-50">
                        <td class="px-5 py-2.5">
                            @if ($product->variants->isNotEmpty())
                            <button type="button" @click="open = ! open" class="flex w-full items-start gap-2 text-left" :aria-expanded="open">
                                <svg class="mt-0.5 h-4 w-4 shrink-0 text-slate-400 transition-transform" :class="open && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                <span>
                                    <span class="block font-semibold text-slate-800">{{ $product->name }}</span>
                                    <span class="block text-xs text-slate-400">{{ $product->sku }} · {{ __('All sizes') }} ·
                                        <span class="text-brand-700">{{ __(':count sizes', ['count' => $product->variants->count()]) }}</span>@if ($ownRates) · <span class="font-semibold text-accent-600">{{ trans_choice(':count own rate|:count own rates', $ownRates, ['count' => $ownRates]) }}</span>@endif
                                    </span>
                                </span>
                            </button>
                            @else
                            <span class="block font-semibold text-slate-800">{{ $product->name }}</span>
                            <span class="block text-xs text-slate-400">{{ $product->sku }}</span>
                            @endif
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
                    <tr class="hover:bg-slate-50" x-show="open" x-cloak>
                        <td class="py-1.5 pl-11 pr-5">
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
                </tbody>
                @empty
                <tbody>
                    <tr><td colspan="4" class="px-5 py-10 text-center text-slate-400">{{ __('No finished items yet.') }}</td></tr>
                </tbody>
                @endforelse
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
