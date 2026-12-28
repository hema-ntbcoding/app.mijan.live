@props([
    'enableCustomConfig'   => true,
    'width'                => '100%',
    'height'               => '100%',
    'minWidth'             => '300px',
    'minHeight'            => '300px',
    'maxWidth'             => 'none',
    'maxHeight'            => 'none',
    'showScrollbar'        => true,
    'borderShow'           => false,
    'borderWidth'          => '0.125rem',
    'borderRadius'         => '0rem',
    'borderColor'          => '#3b82f6',
])

@php
    $frameStyle = 'transform: translate3d(0,0,0);';
    $overlayStyle = 'border-radius:' . $borderRadius . ';';
    
    if ($enableCustomConfig) {
        $frameStyle .= 'width:' . $width . ';';
        $frameStyle .= 'height:' . $height . ';';
        $frameStyle .= 'min-width:' . $minWidth . ';';
        $frameStyle .= 'min-height:' . $minHeight . ';';
        $frameStyle .= $maxWidth !== 'none' ? 'max-width:' . $maxWidth . ';' : '';
        $frameStyle .= $maxHeight !== 'none' ? 'max-height:' . $maxHeight . ';' : '';
        $frameStyle .= 'border-radius:' . $borderRadius . ';';

        if ($borderShow) {
            $overlayStyle .= 'border-style:solid;';
            $overlayStyle .= 'border-width:' . $borderWidth . ';';
            $overlayStyle .= 'border-color:' . $borderColor . ';';
        } else {
            $overlayStyle .= 'border-style:none;border-width:0;';
        }
    } else {
        $frameStyle .= 'width:100%;height:100%;';
        $overlayStyle .= 'border-style:none;border-width:0;';
    }

    // 🚀 Centralized PWA Safe-Area Inset + Scrollbar Styles (Fixes VS Code Linter Warnings)
    $safeAreaStyle = 'padding-bottom: env(safe-area-inset-bottom, 0px); padding-top: env(safe-area-inset-top, 0px); padding-left: env(safe-area-inset-left, 0px); padding-right: env(safe-area-inset-right, 0px);';
    $scrollbarStyle = $showScrollbar ? 'scrollbar-width: auto; -ms-overflow-style: auto;' : 'scrollbar-width: none; -ms-overflow-style: none;';
    $wrapperStyle = $safeAreaStyle . ' ' . $scrollbarStyle;
@endphp

{{-- 🚀 1. ROOT WORLD (Locked Viewport to prevent PWA reload jump) --}}
<div id="world"
     class="w-full h-full overflow-auto hide-scrollbar world-engine box-border bg-slate-200 dark:bg-slate-900"
     x-data="{
         config: {
             enabled: {{ $enableCustomConfig ? 'true' : 'false' }},
             width: '{{ $width }}',
             height: '{{ $height }}',
             minWidth: '{{ $minWidth }}',
             minHeight: '{{ $minHeight }}',
             maxWidth: '{{ $maxWidth }}',
             maxHeight: '{{ $maxHeight }}',
             showScrollbar: {{ $showScrollbar ? 'true' : 'false' }},
             borderShow: {{ $borderShow ? 'true' : 'false' }},
             borderWidth: '{{ $borderWidth }}',
             borderRadius: '{{ $borderRadius }}',
             borderColor: '{{ $borderColor }}'
         }
     }"
>
    {{-- UI Frame --}}
    <div id="ui-frame"
         class="relative flex flex-col shrink-0 bg-transparent overflow-hidden box-border shadow-2xl transition-all duration-300 mx-auto"
         style="{{ $frameStyle }}"
         :style="config.enabled ? `
             transform: translate3d(0,0,0);
             width: ${config.width};
             height: ${config.height};
             min-width: ${config.minWidth};
             min-height: ${config.minHeight};
             max-width: ${config.maxWidth !== 'none' ? config.maxWidth : '100%'};
             max-height: ${config.maxHeight !== 'none' ? config.maxHeight : '100%'};
             border-radius: ${config.borderRadius};
         ` : 'transform: translate3d(0,0,0); width: 100%; height: 100%;'"
    >
        {{-- Border overlay --}}
        <div id="border-overlay"
             class="absolute inset-0 pointer-events-none z-[999] box-border transition-all duration-300"
             style="{{ $overlayStyle }}"
             :style="(config.enabled && config.borderShow) ? `
                 border-style: solid;
                 border-width: ${config.borderWidth};
                 border-color: ${config.borderColor};
                 border-radius: ${config.borderRadius};
             ` : `
                 border-style: none; 
                 border-width: 0;
                 border-radius: ${config.borderRadius};
             `"
        ></div>

        {{-- Dropdown Portals --}}
        <div id="dropdown-portal" class="relative z-[999999]"></div>

        {{-- 📱 2. CENTRAL RESPONSIVE WRAPPER (Auto PWA Safe-Area & Clean Linter) --}}
        <div id="responsive-wrapper"
             class="flex-1 min-h-0 w-full h-full overflow-y-auto overflow-x-hidden relative bg-slate-100 dark:bg-slate-950 box-border flex flex-col transition-all duration-300 {{ $showScrollbar ? '' : 'hide-scrollbar' }}"
             style="{{ $wrapperStyle }}"
             :class="config.showScrollbar ? '' : 'hide-scrollbar'"
             :style="`padding-bottom: env(safe-area-inset-bottom, 0px); padding-top: env(safe-area-inset-top, 0px); padding-left: env(safe-area-inset-left, 0px); padding-right: env(safe-area-inset-right, 0px); ${config.showScrollbar ? 'scrollbar-width: auto; -ms-overflow-style: auto;' : 'scrollbar-width: none; -ms-overflow-style: none;'}`"
        >
             {{ $slot }}
        </div>
    </div>
</div>