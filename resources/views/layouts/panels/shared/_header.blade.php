<div class="flex h-15 w-full items-center gap-2 px-3 sm:h-16 sm:gap-4 sm:px-6">
    <div class="flex min-w-0 flex-1 items-center">
        <h2 class="truncate text-sm font-black tracking-widest text-slate-800 dark:text-white">{{ $pageTitle ?? '' }}</h2>
    </div>

    <div class="flex shrink-0 items-center gap-2">
        <x-pwa.install-button size="xs" />
        <x-reload-btn size="xs" />
        <x-theme-toggle size="xs" :compact="true" />
        @include('layouts.panels.shared._profileMenu', ['userRole' => $userRole])
    </div>
</div>
