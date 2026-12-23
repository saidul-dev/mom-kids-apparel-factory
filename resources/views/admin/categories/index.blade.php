<x-app-layout>
    <x-slot name="title">{{ __('Categories') }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-brand-900">{{ __('Categories') }}</h2>
                <p class="text-sm text-slate-500 mt-0.5">{{ __('Product categories, optionally nested under a parent') }}</p>
            </div>
            @can('inventory.create')
            <button type="button" @click="$dispatch('open-modal', 'category-create')"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 focus:ring-2 focus:ring-accent-500 focus:ring-offset-2">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                {{ __('Add Category') }}
            </button>
            @endcan
        </div>
    </x-slot>

    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[680px] text-sm">
            <thead>
                <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-5 py-3 font-semibold">{{ __('Name') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Parent') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Sub-categories') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Products') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Status') }}</th>
                    <th class="px-5 py-3 font-semibold text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($categories as $category)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3 font-semibold text-slate-800">{{ $category->name }}</td>
                    <td class="px-5 py-3 text-slate-500">{{ $category->parent->name ?? '—' }}</td>
                    <td class="px-5 py-3 text-slate-600">{{ $category->children_count }}</td>
                    <td class="px-5 py-3 text-slate-600">{{ $category->products_count }}</td>
                    <td class="px-5 py-3">
                        @can('inventory.edit')
                        <form method="POST" action="{{ route('categories.toggle-status', $category) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1
                                    {{ $category->status ? 'bg-emerald-50 text-emerald-600 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">
                                {{ $category->status ? __('Active') : __('Inactive') }}
                            </button>
                        </form>
                        @else
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1
                            {{ $category->status ? 'bg-emerald-50 text-emerald-600 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">
                            {{ $category->status ? __('Active') : __('Inactive') }}
                        </span>
                        @endcan
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center justify-end gap-1">
                            @can('inventory.edit')
                            <a href="{{ route('categories.edit', $category) }}" title="{{ __('Edit') }}"
                               class="rounded-lg p-2 text-slate-400 hover:bg-brand-50 hover:text-brand-700">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>
                            </a>
                            @endcan
                            @can('inventory.delete')
                            <form method="POST" action="{{ route('categories.destroy', $category) }}"
                                  onsubmit="return confirm('{{ __('Delete category :name? This cannot be undone.', ['name' => $category->name]) }}');">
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
                    <td colspan="6" class="px-5 py-10 text-center text-slate-400">{{ __('No categories yet — add your first product category.') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        @if ($categories->hasPages())
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $categories->links() }}
        </div>
        @endif
    </div>

    @can('inventory.create')
    <x-modal name="category-create" max-width="md" :show="$errors->any()" focusable>
        <div class="p-6" x-data="{ preview: null }">
            <h2 class="text-lg font-bold text-brand-900">{{ __('Add Category') }}</h2>
            <p class="text-xs text-slate-400 mt-0.5">{{ __('Added categories appear in the list behind this — check it first to avoid duplicates.') }}</p>

            <form method="POST" action="{{ route('categories.store') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf

                <div class="flex items-center gap-4">
                    <div class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200">
                        <template x-if="preview">
                            <img :src="preview" alt="" class="h-full w-full object-cover">
                        </template>
                        <template x-if="!preview">
                            <svg class="h-7 w-7 text-slate-300" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3 3h18M3 3l1.5 18h15L21 3H3Z"/></svg>
                        </template>
                    </div>
                    <label class="cursor-pointer rounded-lg bg-brand-800/5 px-4 py-2 text-xs font-semibold text-brand-800 hover:bg-brand-800/10">
                        {{ __('Choose Image') }}
                        <input type="file" name="icon" accept="image/*" data-compress="100" class="hidden"
                               @change="const f = $event.target.files[0]; if (f) preview = URL.createObjectURL(f)">
                    </label>
                </div>
                <x-input-error class="mt-1" :messages="$errors->get('icon')" />

                <div>
                    <x-input-label for="modal_category_name" :value="__('Category Name')" />
                    <x-text-input id="modal_category_name" name="name" type="text" class="mt-1 block w-full"
                                  :value="old('name')" required autofocus placeholder="{{ __('e.g. Electronics') }}" />
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <x-input-label for="modal_category_parent" :value="__('Parent Category (optional)')" />
                    <div class="mt-1">
                        <x-searchable-select name="parent_id" :options="$parents"
                            :selected="old('parent_id')"
                            placeholder="{{ __('None — top-level category') }}" />
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('parent_id')" />
                </div>

                <div class="flex items-center gap-3 pt-2">
                    <x-primary-button>{{ __('Create Category') }}</x-primary-button>
                    <button type="button" x-on:click="$dispatch('close')" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('Cancel') }}</button>
                </div>
            </form>
        </div>
    </x-modal>
    @endcan
</x-app-layout>
