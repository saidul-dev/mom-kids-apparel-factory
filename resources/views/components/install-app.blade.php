@props(['variant' => 'topbar'])

{{-- Shown only where the browser can install the site (or on iPhone/iPad,
     where it explains how); hidden once it runs as the installed app. --}}
@if ($variant === 'banner')
<div x-data x-show="$store.installApp.available" x-cloak
     class="mb-4 flex items-center gap-3 rounded-2xl bg-brand-900 p-3 text-white shadow-sm">
    <img src="/icons/icon-192.png" alt="" class="h-11 w-11 shrink-0 rounded-xl">
    <div class="min-w-0 flex-1">
        <p class="text-sm font-semibold">{{ __('Install the app') }}</p>
        <p class="text-xs text-brand-200">{{ __('Open it from your home screen in one tap.') }}</p>
    </div>
    <button type="button" @click="$store.installApp.install()"
            class="shrink-0 rounded-lg bg-accent-400 px-3 py-2 text-xs font-bold text-brand-950 hover:bg-accent-300">
        {{ __('Install App') }}
    </button>
</div>
@else
<button type="button" x-data x-show="$store.installApp.available" x-cloak @click="$store.installApp.install()"
        title="{{ __('Install App') }}"
        class="flex items-center gap-2 rounded-lg bg-brand-800 px-2.5 py-2 text-sm font-semibold text-white hover:bg-brand-700 sm:px-3">
    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
    </svg>
    <span class="hidden sm:inline">{{ __('Install App') }}</span>
</button>
@endif
