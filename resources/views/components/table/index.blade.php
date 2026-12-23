@props([
    'records',
    'columns' => [],
    'instanceId',
    'tableTitle' => null,
    'tableDescription' => null, // 👈 PROP FOR SUBTITLE/DESCRIPTION
    'tableIcon' => null,        // 👈 PROP FOR CUSTOM SVG OR PATH
    'searchPlaceholders' => ['Search records...'],
    'isLoading' => null,
    'loadingExcept' => null, // Method names whose requests should NOT trigger the table skeleton (e.g. per-row toggles)
    'emptyTitle' => 'No records found',
    'emptySubtext' => 'There is no data to display at this moment.',
    'emptyIcon' => null,
    'showSearch' => true,      // 👈 NEW PROP
    'showSettings' => true,    // 👈 NEW PROP
    'showCheckboxes' => false, // 👈 Ye decide karega ki By Default ON rahega ya OFF
    'enableCheckboxToggle' => true, // 👈 NEW: Settings me Toggle Switch dikhana hai ya nahi
    'checkboxColumn' => true, // 👈 Template me first column checkbox cell render hota hai ya nahi
])

@php
    // God-Level Normalization Engine: Dynamic Array check aur validation execution
    $isWildcardLoading = is_string($isLoading) && trim($isLoading) === '*';
    $loadingTargets = $isWildcardLoading
        ? null
        : (is_array($isLoading)
            ? implode(',', array_map('trim', $isLoading))
            : (is_string($isLoading) ? str_replace(' ', '', $isLoading) : null));

    $exceptTargets = is_array($loadingExcept)
        ? implode(',', array_map('trim', $loadingExcept))
        : (is_string($loadingExcept) ? str_replace(' ', '', $loadingExcept) : null);

    $showLoadingState = $isWildcardLoading || (bool) $loadingTargets;

    // Wildcard mode can exclude specific methods via `wire:target.except` (Livewire inverted targets)
    $loadingTargetAttribute = $loadingTargets
        ? 'wire:target="'.e($loadingTargets).'"'
        : ($isWildcardLoading && $exceptTargets ? 'wire:target.except="'.e($exceptTargets).'"' : null);
@endphp

<style>
    [x-cloak] { display: none !important; }
    /* Force cursor pointers on pagination items */
    nav[role="navigation"] a, nav[role="navigation"] button { cursor: pointer !important; }
    nav[role="navigation"] [aria-current="page"] span { background-color: #2563eb !important; color: white !important; border-color: #2563eb !important; }
    .dark nav[role="navigation"] [aria-current="page"] span { background-color: #3b82f6 !important; border-color: #3b82f6 !important; }
</style>

<script>
    (function() {
        try {
            var hiddenCols = JSON.parse(localStorage.getItem('hiddenCols_{{ $instanceId }}') || '[]');
            var hasChkCol = {{ $checkboxColumn ? 'true' : 'false' }};
            var showChk = hasChkCol && JSON.parse(localStorage.getItem('showChk_{{ $instanceId }}') || '{{ $showCheckboxes ? "true" : "false" }}');
            var totalCols = {{ count($columns) }};
            var colOffset = hasChkCol ? 2 : 1;
            var css = '';
            // 🚀 GOD-LEVEL DX: Automatically target column by position, no classes needed!
            if (hiddenCols.length > 0) { hiddenCols.forEach(function(i) { css += '#table-wrap-{{ $instanceId }} table tr:not(.empty-state-row) > *:nth-child(' + (i + colOffset) + ') { display: none !important; }\n'; }); }
            if (hasChkCol && !showChk) { css += '#table-wrap-{{ $instanceId }} table tr:not(.empty-state-row) > *:first-child { display: none !important; }\n'; }
            if (hiddenCols.length === totalCols && totalCols > 0 && (!hasChkCol || !showChk)) { css += '#table-wrap-{{ $instanceId }} { display: none !important; }\n'; }
            if (css !== '') { var style = document.createElement('style'); style.id = 'fouc-style-{{ $instanceId }}'; style.textContent = css; document.head.appendChild(style); }
        } catch(e) {}
    })();
</script>

<div x-data="{
    instanceId: '{{ $instanceId }}',
    columns: {{ json_encode($columns) }},
    checkboxColumn: {{ $checkboxColumn ? 'true' : 'false' }},
    initialCheckboxes: {{ $showCheckboxes ? 'true' : 'false' }},
    hiddenColumns: [],
    pinnedLeft: [],
    pinnedRight: [],
    showCheckboxes: false,
    leftOffsets: {},
    rightOffsets: {},
    isSettingsOpen: false,
    isResetting: false, // 🚀 FIX: Loading state track karne ke liye

    // 🚀 GOD-LEVEL UX: Frontend + Backend Hybrid Reset
    async triggerMasterReset() {
        this.isResetting = true; // Spinner on
        this.resetTableLayout(); // Frontend layout reset (instant)
        
        if (typeof $wire.resetFilters === 'function') {
            try {
                await $wire.resetFilters(); // Backend function ka wait karega
            } catch(e) {}
        } else {
            // Agar backend function nahi hai, tab bhi thoda ghumega realistic feel ke liye
            await new Promise(resolve => setTimeout(resolve, 400)); 
        }
        
        this.isResetting = false; // Spinner off
    },

    placeholders: {{ json_encode($searchPlaceholders) }},
    currentPlaceholder: '',
    phIndex: 0,
    charIndex: 0,
    isDeleting: false,

    {{-- 🚀 NEW: Absolute positioning states --}}
    popTop: 0,
    popLeft: 0,

    // 🚀 INKO REPLACE KARO:
    selectedRecords: @entangle('selectedRecords'),
    isAllRecordsSelected: @entangle('isAllRecordsSelected'),
    pageIds: [], 
    
    get allPageSelected() {
        if (this.isAllRecordsSelected) return true;
        return this.pageIds.length > 0 && this.pageIds.every(id => this.selectedRecords.includes(String(id)));
    },
    
    toggleSelectAll() {
        if (this.allPageSelected) {
            this.selectedRecords = this.selectedRecords.filter(id => !this.pageIds.includes(String(id)));
            this.isAllRecordsSelected = false;
        } else {
            let toAdd = this.pageIds.filter(id => !this.selectedRecords.includes(String(id)));
            this.selectedRecords = [...this.selectedRecords, ...toAdd];
        }
    },

    clearSelectionUI() {
        this.selectedRecords = [];
        this.isAllRecordsSelected = false;
    },

    updatePosition() {
        if (!this.isSettingsOpen || !this.$refs.settingsBtn || !this.$refs.settingsPopover) return;
        
        let btnRect = this.$refs.settingsBtn.getBoundingClientRect();
        let portal = document.getElementById('dropdown-portal');
        if (!portal) return;
        
        let portalRect = portal.getBoundingClientRect();

        // 🚀 SMART COLLISION DETECTION ENGINE
        // Popover ki real height measure karo (agar transition ki wajah se hide h, to 350px safe limit)
        let popoverHeight = this.$refs.settingsPopover.offsetHeight || 350; 
        
        // Window (screen) me button ke niche kitni jagah bachi hai?
        let spaceBelow = window.innerHeight - btnRect.bottom;

        // Agar niche jagah kam hai popover se, AUR upar zyada jagah hai -> Upar (TOP) open karo
        if (spaceBelow < popoverHeight && btnRect.top > spaceBelow) {
            this.popTop = (btnRect.top - portalRect.top) - popoverHeight - 8;
        } 
        // Warna default Niche (BOTTOM) open karo
        else {
            this.popTop = (btnRect.bottom - portalRect.top) + 8;
        }

        this.popLeft = (btnRect.right - portalRect.left);
    },

    init() {
        let sCheck = localStorage.getItem('showChk_' + this.instanceId);
        this.showCheckboxes = this.checkboxColumn ? (sCheck ? JSON.parse(sCheck) : this.initialCheckboxes) : false;

        let sLeft = localStorage.getItem('pinnedLeft_' + this.instanceId);
        this.pinnedLeft = sLeft ? JSON.parse(sLeft).map(Number) : this.columns.map((h, i) => h.pinned === 'left' ? i : -1).filter(i => i !== -1);
        let sRight = localStorage.getItem('pinnedRight_' + this.instanceId);
        this.pinnedRight = sRight ? JSON.parse(sRight).map(Number) : this.columns.map((h, i) => h.pinned === 'right' ? i : -1).filter(i => i !== -1);
        let sHidden = localStorage.getItem('hiddenCols_' + this.instanceId);
        this.hiddenColumns = sHidden ? JSON.parse(sHidden).map(Number) : [];

        this.$nextTick(() => { 
            let foucStyle = document.getElementById('fouc-style-' + this.instanceId);
            if (foucStyle) foucStyle.remove();
            this.calculateOffsets(); 
        });

        window.addEventListener('resize', () => { 
            this.calculateOffsets(); 
            if (this.isSettingsOpen) requestAnimationFrame(() => this.updatePosition());
        });

        // 🚀 SMART UX FIX: Page scroll hone par popover auto-close hoga, 
        // lekin popover ke andar column list scroll karne par band nahi hoga.
        window.addEventListener('scroll', (e) => {
            if (this.isSettingsOpen) {
                // Check karo ki scroll event popover ke andar se toh nahi aaya?
                if (this.$refs.settingsPopover && this.$refs.settingsPopover.contains(e.target)) {
                    return; // Agar popover ke andar scroll ho raha hai, toh close mat karo
                }
                
                // Agar window ya table scroll ho rahi hai, toh instantly close kar do
                this.isSettingsOpen = false;
            }
        }, true);

        // 🚀 GOD-LEVEL FIX: Bulletproof Outside Click Detector
        // Ye SVG icons aur teleported elements dono ko bina kisi bug ke handle karega
        window.addEventListener('click', (e) => {
            if (this.isSettingsOpen) {
                let path = e.composedPath(); // 👈 Native JS trick to trace exact click origin
                let insidePopover = this.$refs.settingsPopover && path.includes(this.$refs.settingsPopover);
                let insideBtn = this.$refs.settingsBtn && path.includes(this.$refs.settingsBtn);
                
                // Agar click popover ke bahar hua hai AUR button pe bhi nahi hua hai, tabhi close karo
                if (!insidePopover && !insideBtn) {
                    this.isSettingsOpen = false;
                }
            }
        }, true);

        {{-- Popover open hote hi position block karega --}}
        this.$watch('isSettingsOpen', val => {
            if (val) this.$nextTick(() => this.updatePosition());
        });

        if(this.placeholders.length > 0) this.typeWriter();
    },

    typeWriter() {
        const currentString = this.placeholders[this.phIndex];
        if (this.isDeleting) {
            this.currentPlaceholder = currentString.substring(0, this.charIndex - 1);
            this.charIndex--;
        } else {
            this.currentPlaceholder = currentString.substring(0, this.charIndex + 1);
            this.charIndex++;
        }
        let typeSpeed = this.isDeleting ? 30 : 80;
        if (!this.isDeleting && this.charIndex === currentString.length) { typeSpeed = 2000; this.isDeleting = true; } 
        else if (this.isDeleting && this.charIndex === 0) { this.isDeleting = false; this.phIndex = (this.phIndex + 1) % this.placeholders.length; typeSpeed = 500; }
        setTimeout(() => this.typeWriter(), typeSpeed);
    },

    saveState() {
        localStorage.setItem('showChk_' + this.instanceId, JSON.stringify(this.showCheckboxes));
        localStorage.setItem('hiddenCols_' + this.instanceId, JSON.stringify(this.hiddenColumns));
        localStorage.setItem('pinnedLeft_' + this.instanceId, JSON.stringify(this.pinnedLeft));
        localStorage.setItem('pinnedRight_' + this.instanceId, JSON.stringify(this.pinnedRight));
        this.$nextTick(() => { this.calculateOffsets(); });
    },

    // 🚀 GOD-LEVEL UX: 1-Click Reset Layout
    resetTableLayout() {
        // Agar toggle enable hai tabhi storage se hato, warna ignore karo
        @if($enableCheckboxToggle)
            localStorage.removeItem('showChk_' + this.instanceId);
            this.showCheckboxes = this.initialCheckboxes;
        @endif
        
        localStorage.removeItem('hiddenCols_' + this.instanceId);
        localStorage.removeItem('pinnedLeft_' + this.instanceId);
        localStorage.removeItem('pinnedRight_' + this.instanceId);
        
        this.hiddenColumns = [];
        this.pinnedLeft = this.columns.map((h, i) => h.pinned === 'left' ? i : -1).filter(i => i !== -1);
        this.pinnedRight = this.columns.map((h, i) => h.pinned === 'right' ? i : -1).filter(i => i !== -1);
        
        this.$nextTick(() => { this.calculateOffsets(); });
    },

    toggleColumn(index) {
        if (this.hiddenColumns.includes(index)) this.hiddenColumns = this.hiddenColumns.filter(i => i !== index);
        else this.hiddenColumns.push(index);
        this.saveState();
    },

    togglePinLeft(index) {
        this.pinnedRight = this.pinnedRight.filter(i => i !== index);
        if (this.pinnedLeft.includes(index)) this.pinnedLeft = this.pinnedLeft.filter(i => i !== index);
        else { this.pinnedLeft.push(index); this.pinnedLeft.sort((a, b) => a - b); }
        this.saveState();
    },

    togglePinRight(index) {
        this.pinnedLeft = this.pinnedLeft.filter(i => i !== index);
        if (this.pinnedRight.includes(index)) this.pinnedRight = this.pinnedRight.filter(i => i !== index);
        else { this.pinnedRight.push(index); this.pinnedRight.sort((a, b) => a - b); }
        this.saveState();
    },

    calculateOffsets() {
        // 🚀 GOD-LEVEL: No IDs required! Direct DOM Traversal
        let theadTr = this.$refs.theadContainer ? this.$refs.theadContainer.querySelector('tr') : null;
        if (!theadTr) return;
        let ths = Array.from(theadTr.children);
        
        let currentLeft = (this.checkboxColumn && this.showCheckboxes) ? (ths[0]?.offsetWidth || 48) : 0;
        let domOffset = this.checkboxColumn ? 1 : 0;
        let newLeftOffsets = {};
        this.pinnedLeft.forEach(colIdx => {
            if (!this.hiddenColumns.includes(colIdx)) {
                newLeftOffsets[colIdx] = currentLeft;
                let domIndex = colIdx + domOffset;
                if (ths[domIndex]) currentLeft += ths[domIndex].offsetWidth;
            }
        });
        this.leftOffsets = newLeftOffsets;

        let currentRight = 0;
        let newRightOffsets = {};
        [...this.pinnedRight].reverse().forEach(colIdx => {
            if (!this.hiddenColumns.includes(colIdx)) {
                newRightOffsets[colIdx] = currentRight;
                let domIndex = colIdx + domOffset;
                if (ths[domIndex]) currentRight += ths[domIndex].offsetWidth;
            }
        });
        this.rightOffsets = newRightOffsets;
    },

    isBoundaryLeft(index) {
        let visible = this.pinnedLeft.filter(i => !this.hiddenColumns.includes(i));
        return visible.length > 0 && visible[visible.length - 1] === index;
    },

    isBoundaryRight(index) {
        let visible = this.pinnedRight.filter(i => !this.hiddenColumns.includes(i));
        return visible.length > 0 && visible[0] === index;
    }
}" 
{{-- 🚀 FIX: Removed 'isolate' class to fix z-index stacking context trapping the popover --}}
{{ $attributes->merge(['class' => 'flex flex-col rounded-3xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800/80 dark:bg-slate-900 w-full relative']) }}>
{{-- 🚀 Dynamic Page IDs Sync for Alpine (Triggers instantly on every Livewire pagination) --}}
    <div x-effect="pageIds = {{ json_encode($records->pluck('id')->map(fn($id) => (string)$id)->toArray()) }}" class="hidden"></div>

    {{-- 🚀 AUTOMATED DX: Zero-Class Architecture via nth-child (Updated with empty state immunity) --}}
    <template x-for="index in hiddenColumns" :key="'hidden-'+index">
        <style x-text="`#table-wrap-${instanceId} table tr:not(.empty-state-row) > *:nth-child(${index + (checkboxColumn ? 2 : 1)}) { display: none !important; }`"></style>
    </template>
    <style x-text="`#table-wrap-${instanceId} table tr:not(.empty-state-row) > *:first-child { display: ${(!checkboxColumn || showCheckboxes) ? 'table-cell' : 'none'} !important; }`"></style>
    
    <template x-for="colIdx in pinnedLeft" :key="'pin-l-'+colIdx">
        <style x-text="`
            #table-wrap-${instanceId} table tr:not(.empty-state-row) > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { position: sticky !important; left: ${leftOffsets[colIdx] || 0}px !important; z-index: 10; background-color: #ffffff; ${isBoundaryLeft(colIdx) ? 'box-shadow: 4px 0 10px -2px rgba(0,0,0,0.05); clip-path: inset(0 -15px 0 0);' : ''} }
            .dark #table-wrap-${instanceId} table tr:not(.empty-state-row) > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { background-color: #0f172a; }
            #table-wrap-${instanceId} table thead tr > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { z-index: 30 !important; background-color: #f8fafc; }
            .dark #table-wrap-${instanceId} table thead tr > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { background-color: #1e293b; }
        `"></style>
    </template>
    <template x-for="colIdx in pinnedRight" :key="'pin-r-'+colIdx">
        <style x-text="`
            #table-wrap-${instanceId} table tr:not(.empty-state-row) > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { position: sticky !important; right: ${rightOffsets[colIdx] || 0}px !important; z-index: 10; background-color: #ffffff; ${isBoundaryRight(colIdx) ? 'box-shadow: -4px 0 10px -2px rgba(0,0,0,0.05); clip-path: inset(0 0 0 -15px);' : ''} }
            .dark #table-wrap-${instanceId} table tr:not(.empty-state-row) > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { background-color: #0f172a; }
            #table-wrap-${instanceId} table thead tr > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { z-index: 30 !important; background-color: #f8fafc; }
            .dark #table-wrap-${instanceId} table thead tr > *:nth-child(${colIdx + (checkboxColumn ? 2 : 1)}) { background-color: #1e293b; }
        `"></style>
    </template>

    {{-- 🚀 FIX: Master Toolbar given z-[100] so anything inside it floats above everything else --}}
    <div class="relative z-100 flex flex-col justify-between gap-3 p-4 sm:gap-4 lg:flex-row lg:items-center">
        
        {{-- Left: Title & Description --}}
        @if (isset($title) || $tableTitle)
            <div class="w-full min-w-0 lg:flex-1">
                @if (isset($title))
                    {{ $title }}
                @else
                    <div class="flex items-center gap-3">
                        {{-- Premium Badge Wrapper for Icon --}}
                        <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 shadow-sm border border-blue-100/50 dark:border-blue-500/10">
                            @if ($tableIcon)
                                @if (str_contains($tableIcon, '<svg'))
                                    {!! $tableIcon !!}
                                @else
                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $tableIcon }}" />
                                    </svg>
                                @endif
                            @else
                                {{-- Clean Minimalist Default Grid/Table SVG Icon --}}
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            @endif
                        </div>

                        {{-- Title and Subtitle Stack --}}
                        <div class="space-y-0.5">
                            <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white tracking-tight leading-tight">
                                {{ $tableTitle }}
                            </h2>
                            @if ($tableDescription)
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                    {{ $tableDescription }}
                                </p>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @endif
        
        <div class="flex w-full flex-wrap items-center gap-2.5 sm:gap-3 lg:w-auto lg:flex-nowrap lg:justify-end">

            {{-- 🚀 GOD-LEVEL DX: Custom Actions Slot Injection (Export, Filters, etc.) --}}
            @if(isset($actions))
                <div class="relative flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
            
            {{-- Search Bar (Controlled via Prop): full-width row on mobile, compact field on larger screens --}}
            @if($showSearch)
                <div class="relative order-first w-full min-w-0 sm:order-none sm:w-60 md:w-64 lg:w-72">
                    <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                    {{-- 🚀 GOD-LEVEL UX: Alpine.js Regex Filter jo unwanted characters ko type hi nahi hone dega --}}
                    <input type="text" 
                        maxlength="50" 
                        wire:model.live.debounce.300ms="searchQuery" 
                        {{-- 🚀 MAGIC FIX: Key dabte hi block kar dega, Livewire ko bhanak bhi nahi lagegi --}}
                        @keydown="if (!/^[a-zA-Z0-9\s@\.\-_]$/.test($event.key) && $event.key.length === 1) $event.preventDefault()"
                        @input="if($el.value.length > 0) $el.value = $el.value.replace(/[^a-zA-Z0-9\s@\.\-_]/g, '')"
                        :placeholder="currentPlaceholder" 
                        class="w-full pl-10 pr-4 py-2 text-sm border border-slate-200 dark:border-slate-700/80 rounded-xl bg-slate-50 dark:bg-slate-800/50 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 dark:text-white transition-all shadow-sm">
                    <div wire:loading wire:target="searchQuery" class="absolute right-3.5 top-1/2 -translate-y-1/2">
                        <svg class="animate-spin h-4 w-4 text-blue-500" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                    </div>
                </div>
            @endif

            {{-- Settings Popover Engine (Controlled via Prop) --}}
            @if($showSettings)
                <div class="relative ml-auto shrink-0 sm:ml-0 lg:ml-0">
                    
                    <button type="button" x-ref="settingsBtn" 
                            @click="isSettingsOpen = !isSettingsOpen; if(isSettingsOpen) $nextTick(() => calculateOffsets())" 
                            :class="(isSettingsOpen || isResetting) ? 'bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400 border-blue-200 dark:border-blue-900/50' : 'bg-white dark:bg-slate-900 text-slate-500 border-slate-200 dark:border-slate-700/80'"
                            class="p-2 border rounded-xl transition-all shadow-sm focus:outline-none hover:bg-slate-50 dark:hover:bg-slate-800 flex items-center justify-center cursor-pointer">
                        
                        {{-- 🚀 Default Gear Icon --}}
                        <svg x-show="!isResetting" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>

                        {{-- 🚀 Loading Spinner (Visible only when resetting) --}}
                        <svg x-cloak x-show="isResetting" class="w-5 h-5 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                    </button>
                    
                    {{-- Teleporting to dashboard portal --}}
                    <template x-teleport="#dropdown-portal">
                        {{-- 🚀 FIX: x-ref="settingsPopover" add kiya height measure karne ke liye --}}
                        {{-- 🚀 BUG FIXED: @click.outside hata diya kyuki wo button toggle ke sath race condition kar raha tha --}}
                        <div x-show="isSettingsOpen" x-cloak x-transition.opacity 
                             x-ref="settingsPopover"
                             :style="`position: absolute; top: ${popTop}px; left: ${popLeft}px;`"
                             class="-translate-x-full w-max min-w-60 max-w-[calc(100vw-1rem)] bg-white dark:bg-slate-900 rounded-2xl shadow-xl dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] border border-slate-200 dark:border-slate-700/60 p-3 z-99999 pointer-events-auto">
                            
                            {{-- 🚀 GOD-LEVEL UX: Compact Top Bar (Checkboxes + Reset) in a single line --}}
                            <div class="mb-3 px-1 pb-3 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center gap-4">
                                
                                {{-- Left: Checkbox Toggle (Controlled by enableCheckboxToggle prop) --}}
                                @if($enableCheckboxToggle)
                                    <div class="flex items-center gap-2.5">
                                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                            <input type="checkbox" x-model="showCheckboxes" @change="saveState()" class="sr-only peer">
                                            <div class="w-8 h-4.5 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3.5 after:w-3.5 after:transition-all dark:border-slate-600 peer-checked:bg-blue-600"></div>
                                        </label>
                                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Checkboxes</span>
                                    </div>
                                @else
                                    <div></div> {{-- Spacer to keep Reset button aligned to right --}}
                                @endif

                                {{-- Right: Compact Reset Button (Now resets UI + Livewire Filters) --}}
                                {{-- 🚀 FIX: Ab ye directly humare smart hybrid function ko call karega --}}
                                <button type="button" @click="triggerMasterReset()" class="flex items-center gap-1.5 px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 dark:text-slate-400 dark:hover:text-indigo-400 dark:hover:bg-indigo-500/10 rounded-lg transition-colors cursor-pointer focus:outline-none" title="Reset to Default Layout & Filters">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                    Reset
                                </button>
                                
                            </div>

                            {{-- Columns Header --}}
                            <div class="mb-2 px-2 flex justify-between gap-6">
                                <span class="text-[10px] font-black uppercase tracking-widest text-slate-400">Columns</span>
                                <span class="text-[10px] font-black uppercase tracking-widest text-slate-400 shrink-0">Vis / Pins</span>
                            </div>
                            
                            {{-- Scrollable Columns List --}}
                            <div class="max-h-64 overflow-y-auto space-y-1 custom-scrollbar">
                                @foreach($columns as $index => $column)
                                    <div class="flex items-center justify-between px-2 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50 rounded-xl group gap-3 transition-colors">
                                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300 truncate pr-4">{{ $column['label'] }}</span>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <label class="relative inline-flex items-center cursor-pointer">
                                                <input type="checkbox" :checked="!hiddenColumns.includes({{ $index }})" @change="toggleColumn({{ $index }})" class="sr-only peer">
                                                <div class="w-7 h-4 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:border-slate-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all dark:border-slate-600 peer-checked:bg-blue-600"></div>
                                            </label>
                                            <button type="button" @click.stop.prevent="togglePinLeft({{ $index }})" :class="pinnedLeft.includes({{ $index }}) ? 'text-blue-600 bg-blue-50 dark:bg-blue-500/20' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-300'" class="p-1 rounded-md transition-colors cursor-pointer" title="Pin Left"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"></path></svg></button>
                                            <button type="button" @click.stop.prevent="togglePinRight({{ $index }})" :class="pinnedRight.includes({{ $index }}) ? 'text-blue-600 bg-blue-50 dark:bg-blue-500/20' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-300'" class="p-1 rounded-md transition-colors cursor-pointer" title="Pin Right"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 5l7 7-7 7M5 5l7 7-7 7"></path></svg></button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                        </div>
                    </template>
                </div>
            @endif

        </div>
    </div>

    @if(isset($bulkActions))
        {{ $bulkActions }}
    @endif

    {{-- Main Body Logic: <thead> stays inside <table> for horizontal scroll, Empty State moved below <table> for viewport lock! --}}
    <div id="table-wrap-{{ $instanceId }}" class="overflow-x-auto w-full relative z-0 h-fit custom-scrollbar rounded-b-3xl" @scroll.passive="calculateOffsets()">
        
        <div x-cloak x-show="hiddenColumns.length === columns.length && !showCheckboxes" class="relative z-0 flex flex-col items-center justify-center py-16 px-4 text-center border-t border-slate-200 dark:border-slate-800">
            <div class="w-12 h-12 bg-blue-50 dark:bg-blue-500/10 text-blue-500 rounded-full flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
            </div>
            <h4 class="text-slate-900 dark:text-white font-bold text-lg">No Columns Visible</h4>
            <p class="text-slate-500 text-sm mt-1 max-w-sm">You have hidden all columns. Open settings to enable them.</p>
            <button @click.stop="isSettingsOpen = true" class="mt-4 px-4 py-2 bg-blue-600 text-white text-sm font-bold rounded-xl shadow-sm hover:bg-blue-700 transition-colors cursor-pointer">Enable Columns</button>
        </div>

        <table x-show="hiddenColumns.length < columns.length || showCheckboxes" class="w-full border-collapse min-w-full relative text-sm">
            {{-- 🚀 <thead> always alive so Alpine ref & table filters work seamlessly --}}
            <thead x-ref="theadContainer" class="sticky top-0 bg-slate-50 dark:bg-slate-800 border-y border-slate-200 dark:border-slate-700/60 z-10">
                @if(isset($thead))
                    {{ $thead }}
                @else
                    <x-table.tr>
                        @if(isset($columnCheckbox))
                            {{ $columnCheckbox }}
                        @elseif($showCheckboxes)
                            <x-table.th checkbox="true" />
                        @endif
                        
                        @foreach($columns as $index => $column)
                            <x-table.th :align="$column['align'] ?? 'left'">
                                {{ $column['label'] }}
                            </x-table.th>
                        @endforeach
                    </x-table.tr>
                @endif
            </thead>

            @if($showLoadingState)
                <tbody wire:loading.class.remove="hidden" @if($loadingTargetAttribute) {!! $loadingTargetAttribute !!} @endif class="hidden divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                    @for($i = 0; $i < 5; $i++)
                        <tr class="animate-pulse">
                            <td class="col-chk-{{ $instanceId }} px-5 py-5 sticky left-0 z-10 bg-white dark:bg-slate-900 border-b border-slate-100 dark:border-slate-800"><div class="w-4 h-4 bg-slate-200 dark:bg-slate-700 rounded mx-auto"></div></td>
                            @foreach($columns as $index => $column)
                                <td class="col-{{ $instanceId }}-{{ $index }} px-6 py-5 border-b border-slate-100 dark:border-slate-800"><div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md w-{{ fake()->randomElement(['1/2', '2/3', '3/4', 'full', '1/3']) }}"></div></td>
                            @endforeach
                        </tr>
                    @endfor
                </tbody>
            @endif

            {{-- 🚀 When records exist, render <tbody> normally --}}
            @if(!$records->isEmpty())
                <tbody wire:key="tbody-{{ $instanceId }}" @if($showLoadingState) wire:loading.class="!hidden" @if($loadingTargetAttribute) {!! $loadingTargetAttribute !!} @endif @endif class="divide-y divide-slate-100 dark:divide-slate-800/60 bg-white dark:bg-slate-900 p-0 m-0">
                    {{ $tbody ?? $slot }}
                </tbody>
            @endif
        </table>

        {{-- 🚀 GOD-LEVEL UX: Empty State OUTSIDE <table> but inside scroll wrapper! --}}
        @if($records->isEmpty())
            <div 
                {{-- 🚀 FIX: Agar saare columns hidden hain toh Data Empty State ko bhi hide kar do --}}
                x-show="hiddenColumns.length < columns.length || showCheckboxes"
                wire:key="empty-state-{{ $instanceId }}" 
                @if($showLoadingState) 
                    wire:loading.class="hidden" 
                    @if($loadingTargetAttribute) {!! $loadingTargetAttribute !!} @endif
                @endif
                class="sticky left-0 w-full flex flex-col items-center justify-center py-16 px-4 text-center bg-white dark:bg-slate-900 border-b border-slate-100 dark:border-slate-800/60 z-10"
            >
                
                {{-- Solid Premium Icon Box (Zero Glassmorphism) --}}
                <div class="w-12 h-12 mb-3 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-400 dark:text-slate-500 shadow-sm">
                    {!! $emptyIcon ?? '<svg class="w-6 h-6 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>' !!}
                </div>

                <h4 class="text-sm font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                    {{ $emptyTitle }}
                </h4>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 max-w-sm leading-relaxed">
                    {{ $emptySubtext }}
                </p>

            </div>
        @endif
    </div>

    @if (!$records->isEmpty() && $records->hasPages())
        {{-- 🚀 FIX: Pagination par bhi wire:loading.class="hidden" laga diya taaki loading ke time ye gayab rahe --}}
        <div 
            x-show="hiddenColumns.length < columns.length || showCheckboxes" 
            @if($showLoadingState) 
                wire:loading.class="hidden" 
                @if($loadingTargetAttribute) {!! $loadingTargetAttribute !!} @endif
            @endif
            class="relative z-0 px-6 py-4 border-t border-slate-200 dark:border-slate-800/60 rounded-b-3xl bg-slate-50/50 dark:bg-slate-900/50 text-sm"
        >
            {{ $records->links(data: ['scrollTo' => false]) }}
        </div>
    @endif
</div>