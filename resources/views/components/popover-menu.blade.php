@props([
    'width' => 'w-max min-w-[12rem]', 
    'align' => 'right',               
])

<div 
    {{ $attributes->merge(['class' => 'relative inline-block text-left']) }}
    
    x-data="{
        id: '{{ $attributes->get('wire:key', uniqid('pop_')) }}',
        open: false,
        tracker: null,

        init() {
            // Capture-phase outside click: works even inside popups/drawers that stop click propagation
            this.__outside = (e) => {
                if (!this.open) return;
                const trigger = this.$refs.trigger;
                if (trigger && trigger.contains(e.target)) return;
                if (e.target.closest && e.target.closest('[data-popover-panel]')) return;
                this.close();
            };
            document.addEventListener('pointerdown', this.__outside, true);
        },

        destroy() {
            document.removeEventListener('pointerdown', this.__outside, true);
            this.stopTracking();
        },
        
        // 🧠 Engine Updated: Direct DOM Injection (Zero Lag)
        updatePosition() {
            if (!this.open || !this.$refs.trigger || !this.$refs.menu) return;
            
            let tRect = this.$refs.trigger.getBoundingClientRect();
            let mRect = this.$refs.menu.getBoundingClientRect();
            let vW = window.innerWidth;
            let vH = window.innerHeight;
            
            let spaceBelow = vH - tRect.bottom;
            let spaceAbove = tRect.top;
            
            let cTop = (spaceBelow < mRect.height + 15 && spaceAbove > spaceBelow) 
                       ? tRect.top - mRect.height - 8 
                       : tRect.bottom + 8;

            let cLeft = '{{ $align }}' === 'right' ? tRect.right - mRect.width 
                      : '{{ $align }}' === 'center' ? tRect.left + (tRect.width / 2) - (mRect.width / 2) 
                      : tRect.left;

            if (cLeft + mRect.width > vW - 12) cLeft = vW - mRect.width - 12;
            if (cLeft < 12) cLeft = 12;

            // 🚀 THE FIX: Bypass Alpine Reactivity. Inject directly into DOM for 60FPS sync!
            this.$refs.menu.style.position = 'fixed';
            this.$refs.menu.style.top = `${cTop}px`;
            this.$refs.menu.style.left = `${cLeft}px`;
        },

        startTracking() {
            // Har frame pe coordinates check karega, internal table scroll ho ya page scroll
            const track = () => {
                if (!this.open) return;
                this.updatePosition();
                this.tracker = requestAnimationFrame(track);
            };
            track();
        },

        stopTracking() {
            if (this.tracker) cancelAnimationFrame(this.tracker);
        },

        elevate() {
            let els = [this.$refs.trigger.closest('td'), this.$refs.trigger.closest('th'), this.$refs.trigger.closest('tr')];
            els.forEach(el => {
                if (el) {
                    el.dataset.oldZ = el.style.zIndex || '';
                    el.style.setProperty('z-index', '9999', 'important');
                    if (window.getComputedStyle(el).position === 'static') {
                        el.dataset.oldPos = el.style.position || '';
                        el.style.setProperty('position', 'relative', 'important');
                    }
                }
            });
        },

        resetElevation() {
            let els = [this.$refs.trigger?.closest('td'), this.$refs.trigger?.closest('th'), this.$refs.trigger?.closest('tr')];
            els.forEach(el => {
                if (el) {
                    el.style.zIndex = el.dataset.oldZ || '';
                    if (el.dataset.oldPos !== undefined) {
                        el.style.position = el.dataset.oldPos;
                        delete el.dataset.oldPos;
                    }
                }
            });
        },

        close() {
            if (this.open) {
                this.open = false;
                this.resetElevation();
                this.stopTracking();
            }
        },

        toggle() {
            if (this.open) {
                this.close();
            } else {
                this.open = true;
                this.elevate(); 
                this.$dispatch('close-other-popovers', this.id);
                this.$nextTick(() => {
                    this.updatePosition();
                    this.startTracking();
                });
            }
        }
    }"
    
    @close-other-popovers.window="if ($event.detail !== id) close()"
    @keydown.escape.window="close()"
>
    <button 
        x-ref="trigger" 
        @click="toggle()" 
        type="button" 
        class="focus:outline-none transition-transform active:scale-95 inline-flex items-center justify-center "
    >
        @if(isset($trigger))
            {{ $trigger }}
        @else
            <div class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 10c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0-6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 12c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z"></path></svg>
            </div>
        @endif
    </button>

    {{-- Teleported to body --}}
    <template x-teleport="body" wire:ignore>
        <div 
            x-ref="menu"
            data-popover-panel
            x-show="open" 
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 -translate-y-2"
            class="{{ $width }} bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl rounded-2xl border border-slate-200/80 dark:border-slate-700/80 shadow-[0_10px_30px_-10px_rgba(0,0,0,0.15)] dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] focus:outline-none z-[999999]"
            {{-- 🚀 FIX: Removed :style="`position: ...`" here completely --}}
        >
            <div class="flex flex-col w-full py-2 px-1.5">
                {{ $popover ?? $slot }}
            </div>
        </div>
    </template>
</div>