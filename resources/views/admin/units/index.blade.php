<x-app-layout>
    <x-slot name="title">{{ __('Units') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Units') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Units of measurement used across your products') }}</p>
            </div>
            @can('inventory.create')
            <button type="button" @click="$dispatch('open-modal', 'unit-create')"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:ring-2 focus:ring-accent-500 focus:ring-offset-2">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('Add Unit') }}
            </button>
            @endcan
        </div>
    </x-slot>

    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[560px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-3 font-semibold">{{ __('Name') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Short Name') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Products') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Status') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($units as $unit)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3 font-semibold text-slate-800">{{ $unit->name }}</td>
                    <td class="px-5 py-3 text-slate-600">{{ $unit->short_name }}</td>
                    <td class="px-5 py-3 text-slate-600">{{ $unit->products_count }}</td>
                    <td class="px-5 py-3">
                        @can('inventory.edit')
                        <form method="POST" action="{{ route('units.toggle-status', $unit) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1
                                    {{ $unit->status ? 'bg-emerald-50 text-emerald-600 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">
                                {{ $unit->status ? __('Active') : __('Inactive') }}
                            </button>
                        </form>
                        @else
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1
                            {{ $unit->status ? 'bg-emerald-50 text-emerald-600 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">
                            {{ $unit->status ? __('Active') : __('Inactive') }}
                        </span>
                        @endcan
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center justify-end gap-1">
                            @can('inventory.edit')
                            <a href="{{ route('units.edit', $unit) }}" title="{{ __('Edit') }}"
                               class="rounded-lg p-2 text-slate-400 hover:bg-brand-50 hover:text-brand-700">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>
                            </a>
                            @endcan
                            @can('inventory.delete')
                            <form method="POST" action="{{ route('units.destroy', $unit) }}"
                                  onsubmit="return confirm('{{ __('Delete unit :name? This cannot be undone.', ['name' => $unit->name]) }}');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="{{ __('Delete') }}"
                                        class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                </button>
                            </form>
                            @endcan
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-5 py-10 text-center text-slate-400">{{ __('No units yet — add Pcs, Kg, Litre etc. to start building your product catalogue.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        @if ($units->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $units->links() }}
        </div>
        @endif
    </div>

    @can('inventory.create')
    <x-modal name="unit-create" max-width="md" :show="$errors->any()" focusable>
        <div class="p-6">
            <h2 class="text-lg font-bold text-brand-900">{{ __('Add Unit') }}</h2>
            <p class="text-xs text-slate-400 mt-0.5">{{ __('Added units appear in the list behind this — check it first to avoid duplicates.') }}</p>

            <form method="POST" action="{{ route('units.store') }}" class="mt-4 space-y-4">
                @csrf

                <div>
                    <x-input-label for="modal_unit_name" :value="__('Unit Name')" />
                    <x-text-input id="modal_unit_name" name="name" type="text" class="mt-1 block w-full"
                                  :value="old('name')" required autofocus placeholder="{{ __('e.g. Kilogram') }}" />
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <x-input-label for="modal_unit_short_name" :value="__('Short Name')" />
                    <x-text-input id="modal_unit_short_name" name="short_name" type="text" class="mt-1 block w-full"
                                  :value="old('short_name')" required placeholder="{{ __('e.g. Kg') }}" />
                    <x-input-error class="mt-2" :messages="$errors->get('short_name')" />
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <x-primary-button>{{ __('Create Unit') }}</x-primary-button>
                    <button type="button" x-on:click="$dispatch('close')" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Cancel') }}</button>
                </div>
            </form>
        </div>
    </x-modal>
    @endcan
</x-app-layout>
