@props([
    'size' => 'md', // xs, sm, md, lg
])

@php
    $sizes = [
        'xs' => ['btn' => 'px-2 py-2 text-[10px] gap-1.5', 'icon' => 'size-3.5'],
        'sm' => ['btn' => 'px-2 py-2 text-xs gap-2', 'icon' => 'size-4'],
        'md' => ['btn' => 'px-3 py-2 text-sm gap-2', 'icon' => 'size-5'],
        'lg' => ['btn' => 'px-4 py-2.5 text-base gap-2.5', 'icon' => 'size-6'],
    ];

    $sData = $sizes[$size] ?? $sizes['md'];
@endphp

<div
    x-data="{
        purging: false,
        holding: false,
        hardTriggered: false,
        suppressClick: false,
        holdTimer: null,

        startHold(event) {
            if (this.purging) return;
            if (event && event.pointerType === 'mouse' && event.button !== 0) return;

            this.endHold();
            this.holding = true;
            this.hardTriggered = false;
            this.suppressClick = false;

            this.holdTimer = window.setTimeout(() => {
                this.holdTimer = null;
                this.holding = false;
                this.hardTriggered = true;
                this.suppressClick = true;
                this.purgeAndReload();
            }, 3000);
        },

        endHold() {
            if (this.holdTimer !== null) {
                window.clearTimeout(this.holdTimer);
                this.holdTimer = null;
            }

            this.holding = false;
        },

        handleClick() {
            if (this.purging) return;

            if (this.hardTriggered || this.suppressClick) {
                this.hardTriggered = false;
                this.suppressClick = false;

                return;
            }

            window.location.reload();
        },

        async purgeAndReload() {
            if (this.purging) return;
            this.purging = true;

            // 0. Server-side user data: drawings, AI chat history, private datasets, preferences
            try {
                const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const response = await fetch('{{ route('app.hard-reset') }}', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                });

                if (!response.ok && response.status !== 401) {
                    console.warn('Hard reset: server cleanup failed', response.status);
                }
            } catch (e) {}

            // 1. Client-side storages
            try { localStorage.clear(); } catch (e) {}
            try { sessionStorage.clear(); } catch (e) {}

            // 2. Cache Storage (stale CSS / JS / API caches)
            try {
                if ('caches' in window) {
                    const keys = await caches.keys();
                    await Promise.all(keys.map(key => caches.delete(key)));
                }
            } catch (e) {}

            // 3. Service workers (if any registered by older builds)
            try {
                if ('serviceWorker' in navigator) {
                    const registrations = await navigator.serviceWorker.getRegistrations();
                    await Promise.all(registrations.map(reg => reg.unregister()));
                }
            } catch (e) {}

            // 4. Cookies — keep auth/session cookies so the user stays signed in
            try {
                const keep = ['{{ config('session.cookie') }}'];
                document.cookie.split(';').forEach(cookie => {
                    const eq = cookie.indexOf('=');
                    const name = (eq > -1 ? cookie.substring(0, eq) : cookie).trim();
                    if (!name || keep.includes(name) || name.startsWith('remember_')) return;
                    document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/';
                });
            } catch (e) {}

            // 5. Revalidate the document from the server, then hard reload
            try {
                await fetch(window.location.href, { cache: 'reload', credentials: 'same-origin' });
            } catch (e) {}

            setTimeout(() => window.location.reload(), 450);
        },

        destroy() {
            this.endHold();
        }
    }"
    class="group relative inline-flex w-max"
>
    <button
        type="button"
        data-reload-btn
        @pointerdown="startHold($event)"
        @pointerup="endHold()"
        @pointerleave="endHold()"
        @pointercancel="endHold()"
        @contextmenu.prevent
        @click="handleClick()"
        :disabled="purging"
        aria-label="Refresh — hold 3 seconds for hard reset"
        title="Click to refresh · Hold 3 seconds for hard reset"
        {{ $attributes->merge([
            'class' => 'reload-btn relative inline-flex cursor-pointer select-none items-center justify-center rounded-full border border-slate-200/70 bg-white/80 font-semibold text-slate-700 shadow-sm outline-none backdrop-blur-xl transition-all duration-300 hover:border-slate-300 hover:bg-white hover:shadow-md hover:text-slate-900 active:scale-95 disabled:cursor-not-allowed disabled:opacity-60 disabled:active:scale-100 dark:border-slate-700/60 dark:bg-slate-900/80 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800 dark:hover:text-white ' . $sData['btn'],
        ]) }}
    >
        <span
            class="relative flex shrink-0 items-center justify-center transition-colors {{ $sData['icon'] }}"
            :class="purging ? 'animate-spin text-blue-500 dark:text-blue-400' : holding ? 'text-blue-500 dark:text-blue-400' : 'text-slate-400 group-hover:text-slate-600 dark:text-slate-400 dark:group-hover:text-slate-300'"
            style="animation-duration: 500ms;"
        >
            @if(isset($slot) && $slot->isNotEmpty())
                {{ $slot }}
            @else
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="h-full w-full" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                </svg>
            @endif
        </span>
        <span x-show="holding && !purging" x-cloak class="pointer-events-none absolute bottom-0.5 left-1/2 h-0.5 w-5 -translate-x-1/2 overflow-hidden rounded-full bg-blue-500/20" aria-hidden="true">
            <span class="reload-hold-fill block h-full w-full origin-left rounded-full bg-blue-500"></span>
        </span>
    </button>

</div>
