@props([
    'layout' => 'table',       // 'table' ya 'standalone'
    'showToolbar' => true,     // Table layout me top toolbar control
    'showHeader' => true,      // Table layout me columns th row control
    'rowCount' => 5,          // Kitni lines render krwani h matrix me
    'columns' => [],           // Table mode ke tokens array
    'shape' => 'text-long',    // Standalone mode ka specific token (e.g., 'circle:w-12 h-12')
])

@php
    // Table matrix mapping rules
    $parsedColumns = [];
    if ($layout === 'table' && !empty($columns)) {
        $parsedColumns = array_map(function($col) {
            $parts = explode(':', $col);
            return [
                'type' => $parts[0],
                'value' => $parts[1] ?? 1
            ];
        }, $columns);
    }

    // Dynamic shimmer listing layout sequence (Zero repetitive UI pattern)
    $rowVariances = [
        0 => ['line1' => 'w-28', 'line2' => 'w-16', 'long' => 'w-3/4'],
        1 => ['line1' => 'w-20', 'line2' => 'w-12', 'long' => 'w-1/2'],
        2 => ['line1' => 'w-24', 'line2' => 'w-20', 'long' => 'w-2/3'],
        3 => ['line1' => 'w-32', 'line2' => 'w-14', 'long' => 'w-7/12'],
        4 => ['line1' => 'w-22', 'line2' => 'w-16', 'long' => 'w-4/5'],
    ];

    // Standalone runtime shape syntax parser
    $shapeParts = explode(':', $shape);
    $shapeType = $shapeParts[0];
    $shapeValue = $shapeParts[1] ?? '';
@endphp

@if($layout === 'table')
    {{-- Full Table Skeleton Card Wrapper --}}
    <div {{ $attributes->merge(['class' => 'flex flex-col rounded-3xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800/80 dark:bg-slate-900 w-full animate-pulse']) }}>
        
        {{-- Top Header Section --}}
        @if($showToolbar)
            <div class="flex flex-col md:flex-row md:items-center justify-between p-5 gap-4">
                <div class="flex items-center gap-3 shrink-0">
                    <div class="w-10 h-10 rounded-xl bg-slate-200 dark:bg-slate-800 shadow-sm"></div>
                    <div class="space-y-2">
                        <div class="h-4 bg-slate-200 dark:bg-slate-800 rounded w-40"></div>
                        <div class="h-2.5 bg-slate-100 dark:bg-slate-800/60 rounded w-56"></div>
                    </div>
                </div>
                <div class="flex items-center gap-3 shrink-0 w-full md:w-auto">
                    <div class="h-9 bg-slate-100 dark:bg-slate-800 rounded-xl w-full md:w-72 border border-slate-200/40 dark:border-slate-700/40"></div>
                    <div class="w-9 h-9 border border-slate-200/40 dark:border-slate-700/40 rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                </div>
            </div>
        @endif

        {{-- Scrollable Table Window --}}
        <div class="overflow-x-auto w-full rounded-b-3xl {{ !$showToolbar ? 'rounded-t-3xl' : 'border-t border-slate-100 dark:border-slate-800' }}">
            <table class="w-full border-collapse min-w-full text-sm">
                
                @if($showHeader)
                    <thead class="bg-slate-50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/60">
                        <tr>
                            @foreach($parsedColumns as $col)
                                <th class="px-6 py-4 whitespace-nowrap">
                                    <div class="h-2.5 bg-slate-200 dark:bg-slate-700 rounded {{ $col['type'] === 'checkbox' ? 'w-4.5 mx-auto' : 'w-12' }}"></div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                @endif

                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 bg-white dark:bg-slate-900">
                    @for($i = 0; $i < $rowCount; $i++)
                        @php $v = $rowVariances[$i % 5]; @endphp
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            @foreach($parsedColumns as $col)
                                <td class="px-6 py-4 whitespace-nowrap">
                                    
                                    @if($col['type'] === 'checkbox')
                                        <div class="w-4.5 h-4.5 rounded bg-slate-200 dark:bg-slate-700 shadow-sm"></div>
                                    
                                    @elseif($col['type'] === 'id')
                                        <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md font-mono w-8"></div>
                                    
                                    @elseif($col['type'] === 'text-long')
                                        <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md {{ $v['long'] }}"></div>
                                    
                                    @elseif($col['type'] === 'text-double')
                                        <div class="space-y-1.5">
                                            <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md {{ $v['line1'] }}"></div>
                                            <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded-md {{ $v['line2'] }}"></div>
                                        </div>
                                    
                                    @elseif($col['type'] === 'badge')
                                        <div class="h-6 w-16 bg-slate-200 dark:bg-slate-800 rounded-lg border border-slate-200/40 dark:border-slate-700/40"></div>
                                    
                                    @elseif($col['type'] === 'toggle')
                                        <div class="w-8 h-4 bg-slate-200 dark:bg-slate-700 rounded-full"></div>
                                    
                                    @elseif($col['type'] === 'actions')
                                        <div class="flex items-center gap-1.5">
                                            @for($k = 0; $k < $col['value']; $k++)
                                                <div class="w-7 h-7 border border-slate-200/30 dark:border-slate-700/30 rounded-lg bg-slate-200 dark:bg-slate-800"></div>
                                            @endfor
                                        </div>
                                    @endif

                                </td>
                            @endforeach
                        </tr>
                    @endfor
                </tbody>

            </table>
        </div>
    </div>

@elseif($layout === 'standalone')
    {{-- Standalone Custom Atomic Shapes Render Engine (Bypasses Tables) --}}
    {{-- 🚀 FIX: Removed w-full and added w-fit so it perfectly respects parent flex containers --}}
    <div {{ $attributes->merge(['class' => 'animate-pulse w-fit shrink-0']) }}>
        
        @if($shapeType === 'checkbox')
            <div class="w-4.5 h-4.5 rounded bg-slate-200 dark:bg-slate-700 shadow-sm"></div>
        
        @elseif($shapeType === 'circle')
            <div class="rounded-full bg-slate-200 dark:bg-slate-700 {{ $shapeValue ?: 'w-10 h-10' }}"></div>
        
        @elseif($shapeType === 'id')
            <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md w-8"></div>
        
        @elseif($shapeType === 'text-long')
            <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md {{ $shapeValue ?: 'w-3/4' }}"></div>
        
        @elseif($shapeType === 'text-double')
            <div class="space-y-1.5 w-full">
                <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded-md {{ $shapeValue ?: 'w-24' }}"></div>
                <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded-md w-16 opacity-80"></div>
            </div>
        
        @elseif($shapeType === 'badge')
            <div class="h-6 bg-slate-50 dark:bg-slate-800 rounded-lg border border-slate-200/40 dark:border-slate-700/40 {{ $shapeValue ?: 'w-16' }}"></div>
        
        @elseif($shapeType === 'toggle')
            <div class="w-8 h-4 bg-slate-200 dark:bg-slate-700 rounded-full"></div>
        
        @elseif($shapeType === 'box')
            <div class="bg-slate-100 dark:bg-slate-800 rounded-2xl border border-slate-200/30 dark:border-slate-700/30 {{ $shapeValue ?: 'w-full h-32' }}"></div>
        @endif

    </div>
@endif