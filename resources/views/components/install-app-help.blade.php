{{-- iPhone / iPad: Safari has no install prompt, so say how to add it. --}}
<div x-data x-show="$store.installApp.iosHelp" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center"
     @keydown.escape.window="$store.installApp.iosHelp = false">
    <div class="absolute inset-0 bg-slate-900/50" @click="$store.installApp.iosHelp = false"></div>
    <div class="relative m-3 w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl" style="margin-bottom: max(0.75rem, env(safe-area-inset-bottom))">
        <div class="flex items-center gap-3">
            <img src="/icons/icon-192.png" alt="" class="h-12 w-12 rounded-xl">
            <div>
                <p class="font-bold text-brand-900">{{ __('Install the app') }}</p>
                <p class="text-xs text-slate-500">{{ __('Add it to your Home Screen in Safari:') }}</p>
            </div>
        </div>
        <ol class="mt-4 space-y-3 text-sm text-slate-700">
            <li class="flex items-center gap-3">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-50 text-xs font-bold text-brand-800">1</span>
                <span>{{ __('Tap the Share button') }}
                    <svg class="-mt-1 inline h-5 w-5 text-accent-600" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 8.25H7.5a2.25 2.25 0 0 0-2.25 2.25v9a2.25 2.25 0 0 0 2.25 2.25h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25H15m0-3-3-3m0 0-3 3m3-3V15"/></svg>
                    {{ __('in Safari') }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-50 text-xs font-bold text-brand-800">2</span>
                <span>{{ __('Choose') }} <b>{{ __('Add to Home Screen') }}</b></span>
            </li>
            <li class="flex items-center gap-3">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-50 text-xs font-bold text-brand-800">3</span>
                <span>{{ __('Tap') }} <b>{{ __('Add') }}</b> — {{ __('the app icon appears on your Home Screen.') }}</span>
            </li>
        </ol>
        <button type="button" @click="$store.installApp.iosHelp = false"
                class="mt-5 w-full rounded-lg bg-brand-800 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Got it') }}</button>
    </div>
</div>
