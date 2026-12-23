@props(['position' => 'top-right'])

@php
    $isBottom = str_starts_with($position, 'bottom');

    // Smart positioning logic mapping to pure Tailwind classes
    $positionClassMap = [
        'top-right'     => 'top-0 right-0 sm:top-4 sm:right-4 flex-col items-end',
        'top-left'      => 'top-0 left-0 sm:top-4 sm:left-4 flex-col items-start',
        'top-center'    => 'top-0 left-1/2 -translate-x-1/2 sm:top-4 flex-col items-center',
        'bottom-right'  => 'bottom-0 right-0 sm:bottom-4 sm:right-4 flex-col-reverse items-end',
        'bottom-left'   => 'bottom-0 left-0 sm:bottom-4 sm:left-4 flex-col-reverse items-start',
        'bottom-center' => 'bottom-0 left-1/2 -translate-x-1/2 sm:bottom-4 flex-col-reverse items-center',
    ];
    $positionClass = $positionClassMap[$position] ?? $positionClassMap['top-right'];
@endphp

@once
<style>
    /* Premium Progress Bar Animation */
    @keyframes toast-shrink { from { width: 100%; } to { width: 0%; } }
    .animate-toast-progress { animation: toast-shrink linear forwards; }
    [x-cloak] { display: none !important; }
</style>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('toast', {
            toasts: [],
            queue: [],
            _nextId: 1,
            settings: { maxVisible: 3, overflowMode: 'queue' }, // queue | drop-new | drop-oldest

            add({ message, title = '', type = 'info', duration = 4000 }) {
                const validTypes = ['success', 'danger', 'warning', 'info'];
                if (!validTypes.includes(type)) type = 'info';

                // NOTE: visible ko directly true rakho clean CSS transition ke liye
                const toast = { id: this._nextId++, type, title, message, duration: Math.max(0, Number(duration)), visible: true };

                if (this.toasts.length < this.settings.maxVisible) {
                    this._showToast(toast);
                    return toast.id;
                }

                if (this.settings.overflowMode === 'drop-new') return null;
                
                if (this.settings.overflowMode === 'drop-oldest') {
                    if (this.toasts[0]) this.dismiss(this.toasts[0].id);
                    setTimeout(() => this._showToast(toast), 260);
                    return toast.id;
                }

                this.queue = [...this.queue, toast];
                return toast.id;
            },

            _showToast(toast) {
                // setTimeout(..., 10) hack ko puri tarah remove kar diya
                this.toasts = [...this.toasts, toast];

                if (toast.duration > 0) {
                    setTimeout(() => this.dismiss(toast.id), toast.duration);
                }
            },

            dismiss(id) {
                this.toasts = this.toasts.map(t => t.id === id ? { ...t, visible: false } : t);
                setTimeout(() => {
                    this.toasts = this.toasts.filter(t => t.id !== id);
                    this._flushQueue();
                }, 260); // Wait for tailwind leave transition
            },

            _flushQueue() {
                while (this.toasts.length < this.settings.maxVisible && this.queue.length > 0) {
                    this._showToast(this.queue.shift());
                }
            },

            clear() {
                [...this.toasts].forEach((t, i) => setTimeout(() => this.dismiss(t.id), i * 60));
                this.queue = [];
            }
        });
    });
</script>
@endonce
{{-- 🚀 THE FLOATING CONTAINER --}}
<div
    x-data
    wire:ignore
    x-cloak
    @toast.window="$store.toast.add($event.detail)"
    @notify-toast.window="$store.toast.add($event.detail)"
    id="toast-container"
    role="region"
    aria-live="polite"
    aria-label="Notifications"
    class="fixed z-99999 pointer-events-none flex gap-2.5 p-4 sm:p-0 w-full sm:w-auto {{ $positionClass }}"
>
    <template x-for="toast in $store.toast.toasts" :key="toast.id">

        {{-- 🚀 COMPACT & SHARP TOAST CARD --}}
        <div
            x-show="toast.visible"
            x-cloak
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 {{ $isBottom ? 'translate-y-4 sm:translate-y-0 sm:translate-x-6' : '-translate-y-4 sm:translate-y-0 sm:translate-x-6' }} scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 translate-x-0 scale-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="pointer-events-auto relative overflow-hidden rounded-lg bg-white/95 dark:bg-slate-900/95 backdrop-blur-md border border-slate-200/80 dark:border-slate-800/80 shadow-lg dark:shadow-[0_8px_30px_-10px_rgba(0,0,0,0.6)] w-full sm:w-[320px] flex items-center gap-3 p-3 pr-10 shrink-0 transition-all"
        >
            {{-- ICON (Perfectly Vertically Centered) --}}
            <div class="shrink-0 flex items-center justify-center">
                {{-- Success --}}
                <div x-show="toast.type === 'success'" class="w-6 h-6 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
                </div>
                {{-- Danger --}}
                <div x-show="toast.type === 'danger'" class="w-6 h-6 rounded-full bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </div>
                {{-- Warning --}}
                <div x-show="toast.type === 'warning'" class="w-6 h-6 rounded-full bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                {{-- Info --}}
                <div x-show="toast.type === 'info'" class="w-6 h-6 rounded-full bg-blue-100 dark:bg-blue-500/20 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>

            {{-- TEXT CONTENT (Optimized Baseline) --}}
            <div class="flex-1 min-w-0">
                <p x-show="toast.title" x-text="toast.title" class="text-sm font-bold text-slate-800 dark:text-slate-100 truncate"></p>
                <p x-text="toast.message" class="text-[11.5px] font-medium text-slate-500 dark:text-slate-400" :class="toast.title ? 'mt-0.5 leading-snug' : 'text-sm font-semibold text-slate-700 dark:text-slate-200 leading-tight'"></p>
            </div>

            {{-- CLOSE BUTTON (Perfectly Centered on Y-Axis) --}}
            <button @click="$store.toast.dismiss(toast.id)" class="absolute top-1/2 -translate-y-1/2 right-2 p-1.5 rounded-md text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors focus:outline-none">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18L18 6M6 6l12 12"/></svg>
            </button>

            {{-- 🚀 PROGRESS BAR --}}
            <template x-if="toast.duration > 0">
                <div class="absolute bottom-0 left-0 w-full h-0.5 bg-slate-100 dark:bg-slate-800/50">
                    <div class="h-full animate-toast-progress"
                         :class="{
                             'bg-emerald-500': toast.type === 'success',
                             'bg-rose-500': toast.type === 'danger',
                             'bg-amber-500': toast.type === 'warning',
                             'bg-blue-500': toast.type === 'info'
                         }"
                         :style="`animation-duration: ${toast.duration}ms;`">
                    </div>
                </div>
            </template>
        </div>
    </template>
</div>