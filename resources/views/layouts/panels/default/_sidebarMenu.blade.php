@php
    $accent = [
        'link_active' => 'bg-slate-100 font-semibold text-slate-900 dark:bg-slate-800 dark:text-white',
        'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-700 dark:ring-slate-600',
        'icon_active' => 'text-slate-800 dark:text-slate-200',
        'icon_inactive' => 'text-slate-400 group-hover:text-slate-700 dark:text-slate-500 dark:group-hover:text-slate-300',
    ];
    $isParentActive = request()->routeIs('home');
@endphp

<div class="w-full flex flex-col gap-5 px-3 py-4">
    <div>
        <h3 class="mb-2 px-2 text-[0.65rem] font-extrabold uppercase tracking-widest text-slate-400 dark:text-slate-500">
            Menu
        </h3>

        <nav class="space-y-1">
            <a href="{{ url('/') }}" wire:navigate.hover
               class="group flex cursor-pointer items-center gap-3 rounded-xl px-2.5 py-1.75 text-[13px] transition-all outline-none {{ $isParentActive ? $accent['link_active'] : 'font-medium text-slate-600 hover:bg-slate-100/60 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/50 dark:hover:text-slate-100' }}">

                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg transition-all {{ $isParentActive ? $accent['icon_bg_active'] : 'bg-transparent group-hover:bg-white group-hover:shadow-sm dark:group-hover:bg-slate-700/50' }}">
                    <x-heroicon-o-home class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                </div>

                <span class="flex-1 truncate">Home</span>
            </a>
        </nav>
    </div>
</div>