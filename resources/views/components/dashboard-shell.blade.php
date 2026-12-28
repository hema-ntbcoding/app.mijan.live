<x-responsive-layout>

    <style>
        [x-cloak] { display: none !important; }
        .no-transition * { transition: none !important; animation: none !important; }
        .custom-sidebar-scroll::-webkit-scrollbar { width: 4px; }
        .custom-sidebar-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-sidebar-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .dark .custom-sidebar-scroll::-webkit-scrollbar-thumb { background: #334155; }
    </style>

    {{-- 🚀 MASTER WRAPPER (Vertical Flex Container for Zero-Break Top Banner) --}}
    <div x-data="{ 
            sidebarOpen: window.innerWidth >= 1024,
            isReady: false 
        }" x-init="
            $nextTick(() => { 
                setTimeout(() => isReady = true, 50);
            });
        " @keydown.escape.window="sidebarOpen = false" 
        class="relative flex flex-col h-full w-full overflow-x-hidden bg-slate-100 dark:bg-slate-950 font-sans text-slate-900 dark:text-slate-100" 
        :class="{ 'no-transition': !isReady }">

        {{-- ⚠️ 1. FULL-WIDTH TOP IMPERSONATE BANNER (Renders only when active) --}}
        @if(session()->has('impersonated_by') || session()->has('impersonator_id') || view()->exists('components.impersonate-banner'))
            <x-impersonate-banner />
        @endif

        {{-- 📐 2. INNER DYNAMIC WORKSPACE (Takes exact 100% remaining height) --}}
        <div class="flex-1 min-h-0 flex w-full relative overflow-x-hidden">

            {{-- 📱 MOBILE BACKDROP --}}
            <div x-show="sidebarOpen" 
                 x-cloak 
                 x-transition.opacity.duration.300ms 
                 @click="sidebarOpen = false" 
                 class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-sm lg:hidden! cursor-pointer"></div>

            {{-- ⬅️ 3. SIDEBAR SECTION --}}
            <aside class="fixed lg:relative top-0 left-0 h-dvh lg:h-full z-50 flex flex-col shrink-0 w-65 max-w-65 overflow-hidden bg-white border-r border-slate-200 dark:bg-slate-900 dark:border-slate-800 shadow-xl lg:shadow-none transform-gpu -translate-x-full lg:translate-x-0 lg:ml-0" 
                   :class="{
                        'translate-x-0 lg:ml-0': sidebarOpen,
                        '-translate-x-full lg:-ml-65': !sidebarOpen,
                        'transition-all duration-300 ease-in-out': isReady
                    }">
                
                @if(isset($sidebarLogo) || isset($sidebarHeader))
                    <div class="flex shrink-0 flex-col">
                        {{ $sidebarLogo ?? "" }}
                        {{ $sidebarHeader ?? "" }}
                    </div>
                @endif

                <div class="flex-1 overflow-y-auto custom-sidebar-scroll w-full">
                    {{ $sidebarMenu ?? "" }}
                </div>

                @isset($sidebarFooter)
                    <div class="shrink-0 w-full mt-auto">
                        {{ $sidebarFooter }}
                    </div>
                @endisset
            </aside>

            {{-- 🏗️ 4. MAIN CONTENT COLUMN --}}
            <div class="flex-1 flex flex-col min-w-0 h-full overflow-hidden">

                {{-- 🔝 TOP HEADER --}}
                @isset($header)
                <header data-app-header class="z-30 shrink-0 w-full bg-white/90 border-b border-slate-200 dark:bg-slate-900/90 dark:border-slate-800 shadow-xs backdrop-blur-md">
                    <div class="flex items-center">
                        <div class="flex shrink-0 items-center justify-center pl-3 sm:pl-5">
                            <button type="button" @click="sidebarOpen = !sidebarOpen" class="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 outline-none focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400 dark:hover:bg-slate-700 cursor-pointer transition-colors">
                                {{-- FOLD ICON --}}
                                <svg :class="sidebarOpen ? 'block!' : 'hidden!'" class="h-5 w-5 hidden lg:block" viewBox="2 2 20 20" fill="currentColor">
                                    <path d="M2 7.81125V16.1913C2 17.6813 2.36 18.9212 3.05 19.8713C3.34 20.2913 3.71 20.6612 4.13 20.9513C4.95 21.5513 5.99 21.9012 7.22 21.9812V2.03125C3.94 2.24125 2 4.37125 2 7.81125Z" />
                                    <path d="M20.9507 4.13C20.6607 3.71 20.2907 3.34 19.8707 3.05C18.9207 2.36 17.6807 2 16.1907 2H8.7207V22H16.1907C19.8307 22 22.0007 19.83 22.0007 16.19V7.81C22.0007 6.32 21.6407 5.08 20.9507 4.13ZM15.5007 14.03C15.7907 14.32 15.7907 14.8 15.5007 15.09C15.3507 15.24 15.1607 15.31 14.9707 15.31C14.7807 15.31 14.5907 15.24 14.4407 15.09L11.8807 12.53C11.5907 12.24 11.5907 11.76 11.8807 11.47L14.4407 8.91C14.7307 8.62 15.2107 8.62 15.5007 8.91C15.7907 9.2 15.7907 9.68 15.5007 9.97L13.4807 12L15.5007 14.03Z" />
                                </svg>
                                {{-- UNFOLD ICON --}}
                                <svg :class="!sidebarOpen ? 'block!' : 'hidden!'" class="h-5 w-5 block lg:hidden" viewBox="2 2 20 20" fill="currentColor">
                                    <path d="M7.81 2C6.32 2 5.08 2.36 4.13 3.05C3.71 3.34 3.34 3.71 3.05 4.13C2.36 5.08 2 6.32 2 7.81V16.19C2 19.83 4.17 22 7.81 22H15.28V2H7.81ZM12.12 12.53L9.56 15.09C9.41 15.24 9.22 15.31 9.03 15.31C8.84 15.31 8.65 15.24 8.5 15.09C8.21 14.8 8.21 14.32 8.5 14.03L10.52 12L8.5 9.97C8.2 9.68 8.2 9.2 8.5 8.91C8.8 8.62 9.27 8.62 9.56 8.91L12.12 11.47C12.41 11.76 12.41 12.24 12.12 12.53Z" />
                                    <path d="M16.7793 2.03125V21.9812C18.0093 21.9012 19.0493 21.5513 19.8693 20.9513C20.2893 20.6612 20.6593 20.2913 20.9493 19.8713C21.6393 18.9212 21.9993 17.6813 21.9993 16.1913V7.81125C21.9993 4.37125 20.0593 2.24125 16.7793 2.03125Z" />
                                </svg>
                            </button>
                        </div>
                        <div class="flex-1 min-w-0">
                            {{ $header }}
                        </div>
                    </div>
                </header>
                @endisset

                {{-- 📄 MAIN CONTENT BODY --}}
                <main class="flex-1 overflow-y-auto hide-scrollbar">
                    {{ $slot }}
                </main>

            </div>
        </div>
    </div>
</x-responsive-layout>