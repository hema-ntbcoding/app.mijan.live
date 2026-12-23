<x-dashboard title="Dashboard" :login="false">
    <x-page-container>
        <x-panel-hero
            tone="blue"
            badge="Paper Trading"
            title="Welcome to Mijan — Trading Platform"
            subtitle="Responsive panel layout, components aur theme system ready hai."
        >
            <x-slot:icon>
                <x-heroicon-o-chart-bar class="h-5 w-5" />
            </x-slot:icon>

            <x-slot:actions>
                <a href="#" class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                    <x-heroicon-o-bolt class="h-4 w-4" />
                    Start Trading
                </a>
            </x-slot:actions>
        </x-panel-hero>

        <x-stats-grid>
            <x-stat-card title="Paper Balance" value="$100,000.00" tone="blue" badge="USDT" :progress="100">
                <x-slot:icon>
                    <x-heroicon-o-wallet class="h-4.5 w-4.5" />
                </x-slot:icon>
                <x-slot:metrics>
                    <span class="font-medium text-slate-400">Status:</span>
                    <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">Active</span>
                </x-slot:metrics>
            </x-stat-card>

            <x-stat-card title="Open Orders" value="0" tone="amber" badge="Live" :progress="0">
                <x-slot:icon>
                    <x-heroicon-o-queue-list class="h-4.5 w-4.5" />
                </x-slot:icon>
                <x-slot:metrics>
                    <span class="font-medium text-slate-400">Pending:</span>
                    <span class="font-mono font-bold text-slate-600 dark:text-slate-300">0</span>
                </x-slot:metrics>
            </x-stat-card>

            <x-stat-card title="Today's PnL" value="$0.00" tone="emerald" badge="0.00%">
                <x-slot:icon>
                    <x-heroicon-o-arrow-trending-up class="h-4.5 w-4.5" />
                </x-slot:icon>
                <x-slot:metrics>
                    <span class="font-medium text-slate-400">Realized:</span>
                    <span class="font-mono font-bold text-slate-600 dark:text-slate-300">$0.00</span>
                </x-slot:metrics>
            </x-stat-card>

            <x-stat-card title="Price Alerts" value="0" tone="violet" badge="Active">
                <x-slot:icon>
                    <x-heroicon-o-bell-alert class="h-4.5 w-4.5" />
                </x-slot:icon>
                <x-slot:metrics>
                    <span class="font-medium text-slate-400">Triggered:</span>
                    <span class="font-mono font-bold text-slate-600 dark:text-slate-300">0</span>
                </x-slot:metrics>
            </x-stat-card>
        </x-stats-grid>

        <x-panel-card title="Foundation Ready" subtitle="Layout, responsive shell aur base components wired up">
            <x-slot:icon>
                <x-heroicon-o-rocket-launch class="h-4.5 w-4.5" />
            </x-slot:icon>

            <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2">
                <div class="flex items-start gap-3 rounded-xl border border-slate-200/80 p-3 dark:border-slate-800">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <x-heroicon-o-device-phone-mobile class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">Responsive Layout</p>
                        <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">Mobile drawer, desktop sidebar collapse aur responsive shell.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 rounded-xl border border-slate-200/80 p-3 dark:border-slate-800">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400">
                        <x-heroicon-o-swatch class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">Light / Dark / System Theme</p>
                        <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">Header ke theme toggle se cycle karein.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 rounded-xl border border-slate-200/80 p-3 dark:border-slate-800">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                        <x-heroicon-o-cube class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">UI Components</p>
                        <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">Stat cards, panel cards, hero, buttons, badges, table, popups, toast.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3 rounded-xl border border-slate-200/80 p-3 dark:border-slate-800">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400">
                        <x-heroicon-o-arrows-right-left class="h-4 w-4" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">Next Step: Auth</p>
                        <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">Login/register, roles aur panel routing.</p>
                    </div>
                </div>
            </div>
        </x-panel-card>
    </x-page-container>
</x-dashboard>
