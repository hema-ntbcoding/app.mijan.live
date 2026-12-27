@php
    // Accent palette (ciflow style)
    $accentStyles = [
        'ocean' => [
            'link_active' => 'bg-blue-50/80 font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-blue-200 dark:bg-blue-500/20 dark:ring-blue-400/20',
            'icon_active' => 'text-blue-600 dark:text-blue-400',
            'icon_inactive' => 'text-slate-400 group-hover:text-blue-600 dark:text-slate-500 dark:group-hover:text-blue-400',
        ],
        'amethyst' => [
            'link_active' => 'bg-purple-50/80 font-semibold text-purple-700 dark:bg-purple-500/15 dark:text-purple-300',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-purple-200 dark:bg-purple-500/20 dark:ring-purple-400/20',
            'icon_active' => 'text-purple-600 dark:text-purple-400',
            'icon_inactive' => 'text-slate-400 group-hover:text-purple-600 dark:text-slate-500 dark:group-hover:text-purple-400',
        ],
        'emerald' => [
            'link_active' => 'bg-emerald-50/80 font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-emerald-200 dark:bg-emerald-500/20 dark:ring-emerald-400/20',
            'icon_active' => 'text-emerald-600 dark:text-emerald-400',
            'icon_inactive' => 'text-slate-400 group-hover:text-emerald-600 dark:text-slate-500 dark:group-hover:text-emerald-400',
        ],
        'coral' => [
            'link_active' => 'bg-rose-50/80 font-semibold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-rose-200 dark:bg-rose-500/20 dark:ring-rose-400/20',
            'icon_active' => 'text-rose-600 dark:text-rose-400',
            'icon_inactive' => 'text-slate-400 group-hover:text-rose-600 dark:text-slate-500 dark:group-hover:text-rose-400',
        ],
        'amber' => [
            'link_active' => 'bg-amber-50/80 font-semibold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-amber-200 dark:bg-amber-500/20 dark:ring-amber-400/20',
            'icon_active' => 'text-amber-600 dark:text-amber-400',
            'icon_inactive' => 'text-slate-400 group-hover:text-amber-600 dark:text-slate-500 dark:group-hover:text-amber-400',
        ],
        'slate' => [
            'link_active' => 'bg-slate-100 font-semibold text-slate-900 dark:bg-slate-800 dark:text-white',
            'icon_bg_active' => 'bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-700 dark:ring-slate-600',
            'icon_active' => 'text-slate-800 dark:text-slate-200',
            'icon_inactive' => 'text-slate-400 group-hover:text-slate-700 dark:text-slate-500 dark:group-hover:text-slate-300',
        ],
    ];

    // Portal structure
    $menuGroups = [
        'Overview' => [
            [
                'label' => 'Dashboard',
                'route_suffix' => 'dashboard',
                'icon' => 'home',
                'accent' => 'ocean',
            ],
            [
                'label' => 'Chart',
                'route_suffix' => 'chart',
                'icon' => 'chart',
                'accent' => 'emerald',
            ],
        ],
        'Management' => [
            [
                'label' => 'Traders',
                'route_suffix' => 'traders',
                'icon' => 'users',
                'accent' => 'emerald',
            ],
            [
                'label' => 'AI Prompts',
                'route_suffix' => 'ai-prompts',
                'icon' => 'chat',
                'accent' => 'coral',
            ],
            [
                'label' => 'AI Conversations',
                'route_suffix' => 'ai-conversations',
                'icon' => 'chat',
                'accent' => 'ocean',
            ],
            [
                'label' => 'AI Settings',
                'route_suffix' => 'integrations.ai',
                'icon' => 'sparkles',
                'accent' => 'amethyst',
            ],
        ],
    ];
@endphp

<div class="w-full flex flex-col gap-5 px-3 py-4">
    @foreach ($menuGroups as $groupTitle => $items)
        <div>
            <h3 class="mb-2 px-2 text-[0.65rem] font-extrabold uppercase tracking-widest text-slate-400 dark:text-slate-500">
                {{ $groupTitle }}
            </h3>

            <nav class="space-y-1">
                @foreach ($items as $item)
                    @php
                        $accent = $accentStyles[$item['accent']];
                        $fullRouteName = $userRole . '.' . $item['route_suffix'];
                        $isParentActive = request()->routeIs($fullRouteName . '*');
                        $url = \Illuminate\Support\Facades\Route::has($fullRouteName) ? route($fullRouteName) : '#';
                    @endphp

                    <a href="{{ $url }}" wire:navigate.hover
                       class="group flex cursor-pointer items-center gap-3 rounded-xl px-2.5 py-1.75 text-[13px] transition-all outline-none {{ $isParentActive ? $accent['link_active'] : 'font-medium text-slate-600 hover:bg-slate-100/60 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/50 dark:hover:text-slate-100' }}">

                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg transition-all {{ $isParentActive ? $accent['icon_bg_active'] : 'bg-transparent group-hover:bg-white group-hover:shadow-sm dark:group-hover:bg-slate-700/50' }}">
                            @switch($item['icon'])
                                @case('home')
                                    <x-heroicon-o-home class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('chart')
                                    <x-heroicon-o-chart-bar class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('users')
                                    <x-heroicon-o-users class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('profile')
                                    <x-heroicon-o-user-circle class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('todos')
                                    <x-heroicon-o-clipboard-document-check class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('shield')
                                    <x-heroicon-o-shield-check class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('sparkles')
                                    <x-heroicon-o-sparkles class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                                @case('chat')
                                    <x-heroicon-o-chat-bubble-left-ellipsis class="h-4.5 w-4.5 shrink-0 transition-colors {{ $isParentActive ? $accent['icon_active'] : $accent['icon_inactive'] }}" />
                                    @break
                            @endswitch
                        </div>

                        <span class="flex-1 truncate">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    @endforeach
</div>