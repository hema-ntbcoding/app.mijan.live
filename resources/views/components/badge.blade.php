@props([
    'status' => 'default',  // Backend se aane wala status word
    'label' => null,        // Agar aapko status word ke alawa kuch aur print karwana ho
    'reason' => null,       // Suspended/Blocked reason
    'colorClass' => null,   // Custom override for background/text color
    'dotClass' => null,     // Custom override for dot color
    'icon' => null,         // Custom Icon slot (overrides dot)
    'showDot' => true,      // Dot dikhana hai ya nahi
    'enableTooltip' => true,// Reason par custom chip popover dikhana hai ya nahi
    'loading' => false,     // 👈 SKELETON STATE FLAG
])

@if($loading)
    {{-- LOADING SKELETON STATE --}}
    <div class="h-6 w-20 bg-slate-200 dark:bg-slate-700/60 rounded-lg animate-pulse border border-slate-100 dark:border-slate-800"></div>
@else
    {{-- NORMAL BADGE STATE --}}
    @php
        $status = strtolower($status);
        $displayLabel = $label ?? $status;

        // Default Themes Dictionary
        $themes = [
            'success' => [
                'bg' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400',
                'dot' => 'bg-emerald-500'
            ],
            'warning' => [
                'bg' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
                'dot' => 'bg-amber-500'
            ],
            'danger' => [
                'bg' => 'bg-rose-100 text-rose-700 dark:bg-rose-500/10 dark:text-rose-400',
                'dot' => 'bg-rose-500'
            ],
            'info' => [
                'bg' => 'bg-blue-100 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400',
                'dot' => 'bg-blue-500'
            ],
            'neutral' => [
                'bg' => 'bg-slate-100 text-slate-700 dark:bg-slate-500/10 dark:text-slate-400',
                'dot' => 'bg-slate-500'
            ]
        ];

        // Word Mapper
        $wordMap = [
            'active' => 'success', 'completed' => 'success', 'approved' => 'success', 'success' => 'success', 'delivered' => 'success', 'resolved' => 'success', 'paid' => 'success',
            'pending' => 'info', 'in_progress' => 'warning', 'waiting' => 'warning', 'processing' => 'warning', 'review' => 'warning', 'suspended' => 'warning', 'hold' => 'warning',
            'blocked' => 'danger', 'failed' => 'danger', 'rejected' => 'danger', 'cancelled' => 'danger', 'error' => 'danger', 'banned' => 'danger', 'unpaid' => 'danger',
            'new' => 'info', 'draft' => 'info', 'archived' => 'info', 'info' => 'info', 'shipped' => 'info',
        ];

        // Find theme based on status, fallback to neutral
        $themeKey = $wordMap[$status] ?? 'neutral';
        $selectedTheme = $themes[$themeKey];

        // Apply Overrides if passed from outside
        $finalColor = $colorClass ?? $selectedTheme['bg'];
        $finalDot = $dotClass ?? $selectedTheme['dot'];
    @endphp

    <div class="flex flex-col items-start gap-1 relative w-max">
        {{-- Main Badge --}}
        <span class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[10px] sm:text-xs font-bold uppercase tracking-wider {{ $finalColor }}">
            
            {{-- Icon logic --}}
            @if($icon)
                <span class="shrink-0 flex items-center justify-center">{{ $icon }}</span>
            @elseif($showDot)
                <span class="h-1.5 w-1.5 rounded-full {{ $finalDot }}"></span>
            @endif
            
            {{ $displayLabel }}
        </span>

        {{-- 🚀 FIX: Reason Logic with Custom Alpine.js Popover (Works on Mobile & Isolates from Row Hover) --}}
        @if($reason)
            <div 
                x-data="{ tooltipOpen: false }"
                @mouseenter="tooltipOpen = true"
                @mouseleave="tooltipOpen = false"
                @click="tooltipOpen = !tooltipOpen"
                @click.outside="tooltipOpen = false"
                class="relative mt-0.5 flex items-center cursor-help"
            >
                {{-- Truncated Text --}}
                <span class="block text-[0.65rem] font-semibold text-slate-500 dark:text-slate-400 max-w-37.5 sm:max-w-50 truncate" 
                      @if(!$enableTooltip) title="{{ $reason }}" @endif>
                    <span class="text-rose-500 dark:text-rose-400">Reason:</span> {{ $reason }}
                </span>

                {{-- Custom Chip Popover (Theme-Aware Tooltip managed by Alpine) --}}
                @if($enableTooltip)
                    <div 
                        x-cloak
                        x-show="tooltipOpen"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 translate-y-0"
                        x-transition:leave-end="opacity-0 translate-y-1"
                        class="absolute bottom-full left-0 mb-2 z-50 w-max max-w-65"
                    >
                        {{-- Tooltip Body (Light/Dark Theme Styles) --}}
                        <div class="relative bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs leading-relaxed rounded-xl py-2.5 px-3.5 shadow-xl dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] whitespace-normal border border-slate-200 dark:border-slate-700/60">
                            <span class="text-rose-500 dark:text-rose-400 font-bold mr-1">Reason:</span>{{ $reason }}
                            
                            {{-- The Triangle Pointing Down --}}
                            <div class="absolute -bottom-1.5 left-4 w-3 h-3 bg-white dark:bg-slate-800 transform rotate-45 rounded-sm border-b border-r border-slate-200 dark:border-slate-700/60"></div>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endif