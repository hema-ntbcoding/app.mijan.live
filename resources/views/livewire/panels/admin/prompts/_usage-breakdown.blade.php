@php
    /** @var array<int, array<string, mixed>> $calls */
    $calls = $calls ?? [];
@endphp

@if (!empty($calls))
    <div class="overflow-x-auto rounded-xl border border-slate-200/80 bg-white dark:border-slate-700 dark:bg-slate-900/60" data-ai-usage-breakdown>
        <table class="min-w-full text-left text-[10px]">
            <thead class="bg-slate-50 text-[9px] font-black uppercase tracking-wider text-slate-400 dark:bg-slate-800/60 dark:text-slate-500">
                <tr>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Call</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Type</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Period</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Model</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5 text-right">Cache hit</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5 text-right">Cache miss</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5 text-right">Output</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5 text-right">Total tokens</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5 text-right">Cost</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Finish</th>
                    <th class="whitespace-nowrap px-2.5 py-1.5">Time</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($calls as $call)
                    <tr data-ai-usage-call="{{ $call['call_index'] }}" class="align-top">
                        <td class="whitespace-nowrap px-2.5 py-1.5 font-mono font-bold text-slate-500 dark:text-slate-400">#{{ $call['call_index'] }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5">
                            <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wide {{ $call['kind'] === 'tool_decision' ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' }}">
                                {{ $call['kind_label'] }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-1.5">
                            @php
                                $tier = $call['pricing_tier'] ?? 'off_peak';
                            @endphp
                            <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[9px] font-black uppercase tracking-wide {{ $tier === 'peak' ? 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300' : 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300' }}" data-ai-usage-tier="{{ $tier }}">
                                {{ $call['tier_label'] ?? ($tier === 'peak' ? 'Peak' : 'Off-Peak') }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 font-mono text-[9px] font-bold text-slate-600 dark:text-slate-300">{{ $call['model'] !== '' ? $call['model'] : '—' }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right font-mono font-bold text-slate-600 dark:text-slate-300">{{ number_format((int) $call['cached_tokens']) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right font-mono font-bold text-slate-600 dark:text-slate-300">{{ number_format((int) $call['cache_miss_tokens']) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right font-mono font-bold text-slate-600 dark:text-slate-300">{{ number_format((int) $call['completion_tokens']) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right font-mono font-black text-slate-800 dark:text-slate-100">{{ number_format((int) $call['total_tokens']) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-right font-mono font-black text-violet-700 dark:text-violet-300">{{ $call['cost_display'] }}</td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 font-mono text-[9px] font-bold text-slate-500 dark:text-slate-400">
                            {{ $call['finish_reason'] ?: '—' }}
                            @if (!empty($call['usage_missing']))
                                <span class="ml-1 inline-flex rounded bg-rose-100 px-1 py-0.5 text-[8px] font-black text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">USAGE MISSING</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-1.5 text-slate-400 dark:text-slate-500">
                            @if ($call['called_at'])
                                <x-timezone :value="$call['called_at']" format="DD MMM, hh:mm:ss A" />
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
