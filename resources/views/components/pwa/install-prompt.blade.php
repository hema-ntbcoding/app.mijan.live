@php
    $appName = config('app.name', 'Core Structure');
    $iconUrl = asset('assets/pwa-icons/icon-192x192.png');
@endphp

<div x-data class="pointer-events-none z-50">

    {{-- Android / Desktop (Chromium) — auto install popup when beforeinstallprompt is available --}}
    <div x-cloak
         x-show="$store?.pwa?.showInstallPrompt ?? false"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="translate-y-8 scale-95 opacity-0"
         x-transition:enter-end="translate-y-0 scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="translate-y-0 scale-100 opacity-100"
         x-transition:leave-end="translate-y-8 scale-95 opacity-0"
         data-pwa-install-popup
         role="dialog"
         aria-modal="false"
         aria-labelledby="pwa-install-title"
         class="pointer-events-auto fixed inset-x-0 bottom-4 z-50 flex justify-center px-4 sm:bottom-6">

        <div class="relative w-full max-w-[370px] overflow-hidden rounded-[26px] border border-slate-200/90 bg-white p-4 shadow-[0_24px_60px_-12px_rgba(15,23,42,0.38)] ring-1 ring-black/5 sm:p-5 dark:border-slate-800 dark:bg-slate-950 dark:shadow-[0_24px_60px_-12px_rgba(0,0,0,0.9)] dark:ring-white/10">
            <div class="pointer-events-none absolute -top-16 -right-10 h-36 w-36 rounded-full bg-gradient-to-br from-blue-500/20 via-indigo-500/10 to-cyan-400/20 blur-2xl"></div>

            <div class="relative flex items-start gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white p-1.5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <img src="{{ $iconUrl }}" class="h-full w-full rounded-xl object-contain" alt="{{ $appName }}">
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h3 id="pwa-install-title" class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">Install {{ $appName }} App</h3>
                        <span class="shrink-0 rounded-full bg-blue-50 px-1.5 py-0.5 text-[8px] font-black uppercase tracking-[0.1em] text-blue-600 ring-1 ring-blue-100 ring-inset dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/20">App</span>
                    </div>
                    <p class="mt-0.5 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">Home screen se ek tap me kholo — fast, full-screen aur app jaisa experience.</p>
                </div>

                <button type="button" @click="$store.pwa.dismissPrompt()" aria-label="Close install prompt"
                        class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="relative mt-3 flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2 py-1 text-[9px] font-bold text-slate-600 ring-1 ring-slate-200/70 ring-inset dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">
                    <svg class="h-3 w-3 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 2L4.5 13.5H11L10 22l8.5-11.5H12L13 2z"/></svg>
                    1-tap launch
                </span>
                <span class="inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2 py-1 text-[9px] font-bold text-slate-600 ring-1 ring-slate-200/70 ring-inset dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">
                    <svg class="h-3 w-3 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4h4M20 8V4h-4M4 16v4h4M20 16v4h-4"/></svg>
                    Full screen
                </span>
                <span class="inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2 py-1 text-[9px] font-bold text-slate-600 ring-1 ring-slate-200/70 ring-inset dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">
                    <svg class="h-3 w-3 text-cyan-600 dark:text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="3" width="12" height="18" rx="2.5" stroke-width="2"/><path stroke-linecap="round" stroke-width="2" d="M11 18h2"/></svg>
                    Home screen icon
                </span>
            </div>

            <div class="relative mt-4 flex items-center gap-2">
                <button type="button" data-pwa-install-accept @click="$store.pwa.triggerInstall()"
                        class="inline-flex h-10 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-600 via-indigo-600 to-cyan-500 px-4 text-xs font-black text-white shadow-md shadow-blue-600/20 transition-all hover:from-blue-500 hover:to-cyan-400 active:scale-[0.98]">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M12 3v12m0 0l-4.5-4.5M12 15l4.5-4.5M4.5 20h15"/></svg>
                    Install App
                </button>
                <button type="button" data-pwa-install-dismiss @click="$store.pwa.dismissPrompt()"
                        class="inline-flex h-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-bold text-slate-500 transition hover:bg-slate-50 hover:text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                    Not now
                </button>
            </div>
        </div>
    </div>

    {{-- Apple iOS Safari Add to Home Screen guide --}}
    <div x-cloak
         x-show="$store?.pwa?.showIOSGuide ?? false"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="translate-y-8 scale-95 opacity-0"
         x-transition:enter-end="translate-y-0 scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="translate-y-0 scale-100 opacity-100"
         x-transition:leave-end="translate-y-8 scale-95 opacity-0"
         class="pointer-events-auto fixed inset-x-0 bottom-20 z-50 flex justify-center px-4 sm:bottom-6">

        <div class="relative w-full max-w-[325px] overflow-hidden rounded-[26px] border border-slate-200/90 bg-white p-4 shadow-[0_20px_50px_-10px_rgba(15,23,42,0.3)] ring-1 ring-black/5 sm:p-5 dark:border-slate-800 dark:bg-slate-950 dark:shadow-[0_20px_50px_-10px_rgba(0,0,0,0.9)] dark:ring-white/10">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 dark:border-slate-800">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-7 w-7 items-center justify-center rounded-xl border border-slate-200 bg-slate-100 p-1 dark:border-slate-800 dark:bg-slate-900">
                        <img src="{{ $iconUrl }}" class="h-full w-full object-contain" alt="{{ $appName }}">
                    </div>
                    <span class="text-xs font-black text-slate-900 dark:text-white">Install on iPhone / iPad</span>
                </div>
                <button type="button" @click="$store.pwa.dismissPrompt()" class="cursor-pointer p-1 text-slate-400 hover:text-slate-800 dark:hover:text-slate-200" aria-label="Close">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="space-y-2.5 py-3">
                <div class="flex items-center gap-2.5 text-[11px] font-medium text-slate-700 dark:text-slate-200">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-[10px] font-bold text-blue-600 dark:text-cyan-400">1</span>
                    <span>Tap Safari <strong>Share</strong> button (box with arrow up)</span>
                </div>
                <div class="flex items-center gap-2.5 text-[11px] font-medium text-slate-700 dark:text-slate-200">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-[10px] font-bold text-blue-600 dark:text-cyan-400">2</span>
                    <span>Scroll down and select <strong>Add to Home Screen</strong></span>
                </div>
            </div>

            <div class="flex items-center justify-center gap-1 pt-1 text-center text-[10.5px] font-bold text-blue-600 dark:text-cyan-400">
                <span>Look at the bottom navigation bar</span>
                <svg class="h-3.5 w-3.5 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
            </div>
        </div>
    </div>

    {{-- New version ready pill --}}
    <div x-cloak
         x-show="$store?.pwa?.updateAvailable ?? false"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="-translate-y-8 scale-95 opacity-0"
         x-transition:enter-end="translate-y-0 scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="translate-y-0 scale-100 opacity-100"
         x-transition:leave-end="-translate-y-8 scale-95 opacity-0"
         class="pointer-events-auto fixed inset-x-0 top-4 z-50 flex justify-center px-4">

        <div class="flex w-full max-w-[310px] items-center justify-between gap-2.5 rounded-2xl border border-cyan-500/40 bg-slate-950 px-3.5 py-2.5 text-white shadow-2xl shadow-cyan-500/25">
            <div class="flex min-w-0 items-center gap-2.5">
                <span class="relative flex h-2.5 w-2.5 shrink-0">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-cyan-400 opacity-75"></span>
                    <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-cyan-500"></span>
                </span>
                <span class="truncate text-xs font-bold text-slate-100">New Update Ready</span>
            </div>

            <button type="button"
                    @click="$store.pwa.applyUpdate()"
                    class="shrink-0 cursor-pointer rounded-xl bg-gradient-to-r from-blue-600 via-indigo-600 to-cyan-500 px-3 py-1.5 text-[11px] font-extrabold text-white shadow-md transition-all hover:from-blue-500 hover:to-cyan-400 active:scale-95">
                Reload App
            </button>
        </div>
    </div>
</div>
