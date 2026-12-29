@php
    $menuUser = auth()->user();
    $menuInitials = $menuUser?->initials ?? 'U';
    $menuName = $menuUser?->full_name ?? 'Guest';
    $menuEmail = $menuUser?->email ?? '';
@endphp

<div
    x-data="{
        open: false,
        name: @js($menuName),
        initials: @js($menuInitials),
        email: @js($menuEmail),
        openDrawer(drawer, eventName) {
            this.open = false;
            $store.popup.open(drawer);
            Livewire.dispatch(eventName);
        },
    }"
    @profile-updated.window="name = $event.detail.name ?? name; initials = $event.detail.initials ?? initials; email = $event.detail.email ?? email"
    @pointerdown.capture.window="if (open && ! $el.contains($event.target)) open = false"
    @click.away="open = false"
    @keydown.escape.window="open = false"
    class="relative"
>
    <button type="button" @click="open = !open" class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-1.5 text-left transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700">
        <span class="flex h-7 w-7 items-center justify-center rounded-full bg-gradient-to-br from-blue-600 to-indigo-600 text-[10px] font-black text-white" x-text="initials">{{ $menuInitials }}</span>
        <span class="hidden min-w-0 flex-col sm:flex">
            <span class="max-w-28 truncate text-xs leading-tight font-bold text-slate-800 dark:text-slate-100" x-text="name">{{ $menuName }}</span>
            <span class="text-[9px] font-black tracking-wider text-slate-400 uppercase dark:text-slate-500">{{ $menuUser?->role ?? '' }}</span>
        </span>
        <x-heroicon-o-chevron-down class="h-3.5 w-3.5 text-slate-400" />
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right class="absolute right-0 z-50 mt-2 w-60 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900">
        <div class="border-b border-slate-100 px-3 py-2 dark:border-slate-800">
            <p class="truncate text-xs font-bold text-slate-800 dark:text-slate-100" x-text="name">{{ $menuName }}</p>
            <p class="truncate text-[11px] text-slate-500 dark:text-slate-400" x-text="email">{{ $menuEmail }}</p>
        </div>

        <button
            type="button"
            @click="openDrawer('profile-info-drawer', 'open-profile-info-drawer')"
            class="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-left text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800"
        >
            <x-heroicon-o-user-circle class="h-4 w-4" /> Update Profile
        </button>

        <button
            type="button"
            @click="openDrawer('profile-password-drawer', 'open-password-drawer')"
            class="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-left text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800"
        >
            <x-heroicon-o-lock-closed class="h-4 w-4" /> Change Password
        </button>

        <button
            type="button"
            x-show="$store.pwa && !$store.pwa.isInstalled && ($store.pwa.deferredPrompt || $store.pwa.isIOS)"
            x-cloak
            @click="open = false; $store.pwa.openInstall()"
            class="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-left text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800"
        >
            <x-heroicon-o-arrow-down-tray class="h-4 w-4" /> Install App
        </button>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10">
                <x-heroicon-o-arrow-left-on-rectangle class="h-4 w-4" /> Logout
            </button>
        </form>
    </div>
</div>