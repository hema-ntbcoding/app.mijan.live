<?php

namespace App\Services\Ai;

class AiToolCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_drawings',
                    'description' => 'Get the current drawings on the user chart with ids, tool, label, anchors (time, price), settings, source, timeframe and group_id. Call this before updating or deleting a specific drawing when its id is not in the snapshot or after chart changes.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'limit' => ['type' => 'integer', 'description' => 'Maximum drawings to return (default 50, max 80).'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'create_drawings',
                    'description' => 'Plot one or more markings on the user chart as a single undoable group. Use built-in tools first. Common tools: fvg_zone (2 anchors = opposite corners of the exact imbalance gap: bearish [{time:candle1.time, price:candle1.low}, {time:candle3.time, price:candle3.high}], bullish [{time:candle1.time, price:candle1.high}, {time:candle3.time, price:candle3.low}]; settings.direction bullish|bearish, settings.label), candle_marker (1 anchor at candle time + price; settings.direction bullish|bearish|neutral, settings.pattern, settings.label), horizontal_line (1 anchor; settings.text optional label), trend_line (2 anchors), rectangle (2 anchors; settings.fill, extendLeft, extendRight), long_position and short_position (3 anchors: entry, target, stop), fib_retracement (2 anchors), pin_point or text (1 anchor), circle (2 anchors), vertical_line (1 anchor), brush (2+ anchors). Anchor times MUST be unix timestamps in seconds from the snapshot candles (time_epoch). Anchor prices MUST be realistic numeric prices from the snapshot near the requested levels. Optional style settings: color "#rrggbb", width 1-4, fill true|false. ALWAYS keep AI labels/text very short and compact (max ~22 chars, e.g. "STH 3662.637", "FVG 15m 3635.745-3633.524", "Bull Engulf") — never write long sentences, dates/times or repeated words in drawing labels. ALWAYS set settings.extendRight:true for horizontal_line, rectangle and fvg_zone so every AI marking extends to the right edge of the chart.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'drawings' => [
                                'type' => 'array',
                                'minItems' => 1,
                                'maxItems' => 20,
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'tool' => [
                                            'type' => 'string',
                                            'enum' => [
                                                'trend_line',
                                                'horizontal_line',
                                                'vertical_line',
                                                'price_range',
                                                'long_position',
                                                'short_position',
                                                'fib_retracement',
                                                'rectangle',
                                                'circle',
                                                'brush',
                                                'pin_point',
                                                'fvg_zone',
                                                'candle_marker',
                                                'text',
                                            ],
                                        ],
                                        'points' => [
                                            'type' => 'array',
                                            'minItems' => 1,
                                            'maxItems' => 16,
                                            'items' => [
                                                'type' => 'object',
                                                'properties' => [
                                                    'time' => ['type' => 'integer', 'description' => 'Unix timestamp in seconds from a snapshot candle.'],
                                                    'price' => ['type' => 'number', 'description' => 'Price level from the snapshot.'],
                                                ],
                                                'required' => ['time', 'price'],
                                                'additionalProperties' => false,
                                            ],
                                        ],
                                        'label' => ['type' => 'string', 'description' => 'Optional short compact label (keep max ~22 characters, e.g. "STH 3662.637" or "Bull Engulf").'],
                                        'settings' => [
                                            'type' => 'object',
                                            'description' => 'Tool style/options object. Examples: color "#10b981", width 2, fill true, direction "bullish", pattern "bullish_engulfing", label "15m 3635.745-3633.524", text "R 3639.907", extendRight true, showPriceLabels true. Always set extendRight true on horizontal_line, rectangle and fvg_zone, and keep label/text compact (<=22 chars).',
                                            'additionalProperties' => true,
                                        ],
                                        'timeframe' => ['type' => 'string', 'description' => 'Optional timeframe token (e.g. 1m, 5m, 1h). Omit to show on all timeframes.'],
                                    ],
                                    'required' => ['tool', 'points'],
                                    'additionalProperties' => false,
                                ],
                            ],
                            'timeframe' => ['type' => 'string', 'description' => 'Optional default timeframe for every drawing in this call. Omit for all timeframes.'],
                        ],
                        'required' => ['drawings'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'update_drawing',
                    'description' => 'Modify an existing drawing: move or resize anchors (patch.points), change colors/styles/options (patch.settings, merged with existing settings), rename its label (patch.label) or timeframe. Identify it with id from get_drawings or the snapshot, or omit id and use target "latest" (newest drawing) or "latest_ai" (newest AI-created drawing). Keep labels/text short and compact (max ~22 chars); keep settings.extendRight:true on horizontal_line, rectangle and fvg_zone.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Drawing id from get_drawings or the snapshot.'],
                            'target' => ['type' => 'string', 'enum' => ['latest', 'latest_ai'], 'description' => 'Used when id is omitted.'],
                            'patch' => [
                                'type' => 'object',
                                'properties' => [
                                    'points' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'time' => ['type' => 'integer'],
                                                'price' => ['type' => 'number'],
                                            ],
                                            'required' => ['time', 'price'],
                                        ],
                                        'description' => 'Complete replacement anchor list. Count must match the tool point count (1, 2 or 3). Only include when moving or resizing.',
                                    ],
                                    'settings' => ['type' => 'object', 'description' => 'Settings to merge into the existing style/options (color hex, width, fill, label, direction, pattern, text, extendRight, etc). Keep extendRight true for horizontal_line, rectangle and fvg_zone; keep label/text compact (<=22 chars).', 'additionalProperties' => true],
                                    'label' => ['type' => 'string', 'description' => 'New compact label text (max ~22 characters recommended). Empty string clears it.'],
                                    'timeframe' => ['type' => 'string', 'description' => 'New timeframe token, or "all" to show on all timeframes.'],
                                ],
                                'additionalProperties' => false,
                            ],
                        ],
                        'required' => ['patch'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'delete_drawings',
                    'description' => 'Remove drawings from the chart. Prefer explicit ids from get_drawings or the snapshot. Or use scope: "latest" for the single newest drawing, "ai" for all AI-created drawings on this chart, "all" for every drawing on this chart. Use scope "all" only when the user explicitly asks to clear or remove all drawings; use "ai" only when they ask to remove all AI or bot markings.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Explicit drawing ids to delete.'],
                            'scope' => ['type' => 'string', 'enum' => ['latest', 'ai', 'all'], 'description' => 'Fallback when ids is omitted.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'scan_fvgs',
                    'description' => 'Deterministically detect Fair Value Gaps / imbalances using the EXACT MQL-parity chart FVG algorithm (same as the chart FVG overlay: 3-candle BISI/SIBI, Volume Imbalance, ray-traced mitigation, inversion IFVG support/resistance flip and 50% CE) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for FVG/imbalance scan or marking requests — never scan candles mentally and never invent gap coordinates; returned top/bottom/MID/time/type values are exact chart values. Default view matches chart overlay defaults: standard FVG_BULL/FVG_BEAR + inversion IFVG_BULL/IFVG_BEAR; VOL_IMB is opt-in via types. By default it includes mitigated/used zones too (used standard FVG grey); set unused_only:true only when the user asks for unused/unmitigated FVGs, which skips mitigated zones and already-marked overlapping zones. Supports multi-timeframe scanning: pass source_timeframe (e.g. "10m", "5m", "15m", "1h") to scan that timeframe while the chart stays on its current timeframe. count accepts up to 50 and MUST equal the number the user asked for (e.g. user asks 10 FVG → count:10). When plot=true it directly draws the selected zones as fvg_zone drawings with exact coordinates, compact labels and extendRight:true (visible on the current chart) and returns the created drawing ids — do not call create_drawings again for the same zones. Requires FVG feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw FVG manually.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'direction' => ['type' => 'string', 'enum' => ['any', 'bullish', 'bearish'], 'description' => 'Filter by direction (bullish = FVG_BULL/IFVG_BULL, bearish = FVG_BEAR/IFVG_BEAR; any = all selected types). Default "any".'],
                            'types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['FVG_BULL', 'FVG_BEAR', 'IFVG_BULL', 'IFVG_BEAR', 'VOL_IMB']], 'description' => 'Optional exact chart FVG types to include. Omit for chart-default standard + inversion FVG (FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR). Include VOL_IMB only when the user asks for volume imbalance.'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many of the latest qualifying FVGs to return/plot. Default 1. Use exactly the count the user requested.'],
                            'unused_only' => ['type' => 'boolean', 'description' => 'false (default) = match chart overlay and include mitigated/used zones too; true = only unmitigated zones not already covered by an existing fvg_zone drawing. Set true only when the user asks for unused/unmitigated/open FVG.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw the selected zones on the chart with fvg_zone and return created drawings; false = scan only.'],
                            'source_timeframe' => ['type' => 'string', 'description' => 'Optional source timeframe to scan, e.g. "10m", "5m", "15m", "1h", "4h", "1D". Fetches the exact 300-candle window for that timeframe and runs the same chart FVG algorithm; the chart timeframe is NOT changed. Omit to scan the currently loaded chart timeframe candles. Plotted drawings are visible on the current chart.'],
                        ],
                        'required' => ['plot'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'scan_blocks',
                    'description' => 'Deterministically detect institutional blocks using the EXACT MQL-parity chart Blocks algorithm (same as the chart Blocks overlay: validated Order Blocks OB_BULL/OB_BEAR, breaker inversions BREAKER_BULL/BREAKER_BEAR, rejection wick blocks REJECT_BULL/REJECT_BEAR, ray-traced mitigation and 50% mean threshold) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for blocks / order block / breaker block / rejection block marking requests — never invent block coordinates; returned top/bottom/mid/time/type values are exact chart values. Default view matches chart overlay defaults: OB + Breaker types; REJECT types are opt-in via types. By default includes mitigated/used zones too (used standard blocks grey); set unused_only:true only when the user asks for unmitigated/open blocks. Supports multi-timeframe via source_timeframe while the chart stays on its current timeframe. count accepts up to 50 and should equal the requested number. When plot=true it draws exact zones as fvg_zone drawings with compact labels and extendRight:true and returns created drawing ids — do not redraw them. Requires Blocks feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw blocks manually.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['OB_BULL', 'OB_BEAR', 'BREAKER_BULL', 'BREAKER_BEAR', 'REJECT_BULL', 'REJECT_BEAR']], 'description' => 'Optional exact chart block types to include. Omit for chart-default order blocks + breakers (OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR). Include REJECT_* only when the user asks for rejection/wick blocks.'],
                            'direction' => ['type' => 'string', 'enum' => ['any', 'bullish', 'bearish'], 'description' => 'Filter by side (bullish demand/support types vs bearish supply/resistance types). Default "any".'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many of the latest qualifying blocks to return/plot. Default 1. Use exactly the count the user requested.'],
                            'unused_only' => ['type' => 'boolean', 'description' => 'false (default) = match chart overlay and include mitigated/used zones too; true = only unmitigated zones not already covered by an existing zone drawing.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw the selected blocks on the chart and return created drawings; false = scan only.'],
                            'source_timeframe' => ['type' => 'string', 'description' => 'Optional source timeframe to scan, e.g. "15m", "1h", "4h", "1D". Fetches the exact 300-candle window for that timeframe and runs the same chart Blocks algorithm; the chart timeframe is NOT changed. Omit to scan the currently loaded chart timeframe candles.'],
                        ],
                        'required' => ['plot'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'scan_swings',
                    'description' => 'Deterministically detect SMC swing levels using the EXACT chart Levels algorithm (same MQL-parity engine as the chart Levels overlay: raw fractals → strict high/low alternation → STH/STL → ITH/ITL promotion → LTH/LTL macro promotion, plus mitigation time and broken/used status) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for STH/STL/ITH/ITL/LTH/LTL/swing-high/swing-low requests AND for generic "Levels" / "chart Levels" / "<timeframe> ke levels mark karo" requests (the chart Levels indicator) — never guess from raw candles; returned type, price, time and broken status are exact chart Levels values. kind high defaults to STH only, low to STL only, both to STH+STL; pass types explicitly for promoted tiers or all Levels types (e.g. ["STH","STL","ITH","ITL","LTH","LTL"]; for generic "Levels mark karo" use all six). Supports multi-timeframe scanning via source_timeframe (e.g. "1h", "4h", "15m", "1D") while the chart stays on its current timeframe. count accepts up to 50 per side and should equal the requested number. When plot=true it directly draws horizontal lines at the exact levels with compact type+price labels and extendRight:true (visible on the current chart) and returns created drawings — do not redraw manually. Requires Levels feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw these levels manually.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'kind' => ['type' => 'string', 'enum' => ['high', 'low', 'both'], 'description' => 'high = high-side levels (default type STH only); low = low-side levels (default type STL only); both = high + low sides (default types STH + STL).'],
                            'types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['STH', 'STL', 'ITH', 'ITL', 'LTH', 'LTL']], 'description' => 'Optional exact chart Levels types to include. Use the exact types the user named, e.g. ["STH","STL"] for STH/STL, ["ITH"] for ITH, or all six for the full chart Levels set. When types is provided it overrides the kind defaults.'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many latest levels per side to return/plot. Default 3. Use exactly the count the user requested.'],
                            'include_broken' => ['type' => 'boolean', 'description' => 'true (default) = include mitigated/used levels too (grey, same as chart Levels default); false = only unbroken/active levels.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw horizontal lines at the exact detected levels and return created drawings; false = scan only.'],
                            'source_timeframe' => ['type' => 'string', 'description' => 'Optional source timeframe to scan, e.g. "1h", "4h", "15m", "1D". Fetches the exact 300-candle window for that timeframe and runs the same chart Levels algorithm; the chart timeframe is NOT changed. Omit to scan the currently loaded chart timeframe candles. Plotted drawings are visible on the current chart.'],
                        ],
                        'required' => ['kind', 'plot'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'scan_levels',
                    'description' => 'Deterministically find key support and resistance levels near the current price from the EXACT chart Levels algorithm (same MQL-parity swing levels as the chart Levels overlay): resistance = nearest high-side levels above current price, support = nearest low-side levels below current price, preferring unbroken/active levels first. Use this ONLY for key support/resistance / S-R marking requests; for the chart Levels indicator (STH/STL/ITH/ITL/LTH/LTL) or generic "<TF> levels mark karo" use scan_swings. Supports multi-timeframe scanning via source_timeframe (exact 300-candle window) while the chart stays on its current timeframe. When plot=true it directly draws horizontal lines with compact R/S + price labels and extendRight:true (visible on the current chart) and returns the created drawings. Requires Levels feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw these levels manually.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'count_per_side' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'How many support and resistance levels to return/plot. Default 2 each. Use the count the user requested.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw horizontal lines at the levels and return created drawings; false = scan only.'],
                            'source_timeframe' => ['type' => 'string', 'description' => 'Optional source timeframe to scan, e.g. "1h", "4h", "15m". Fetches the exact 300-candle window for that timeframe; the chart timeframe is NOT changed. Omit to scan the currently loaded chart timeframe candles.'],
                        ],
                        'required' => ['plot'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'scan_candle_patterns',
                    'description' => 'Deterministically detect recent candlestick patterns and optionally mark them with candle_marker drawings. Supported patterns: bullish_engulfing, bearish_engulfing, hammer, shooting_star, doji. ALWAYS use this for candle pattern marking requests. Uses the currently loaded chart candles or the exact 300-candle server window for source_timeframe while the chart stays on its current timeframe. count accepts up to 20. When plot=true it draws a marker at each matched candle low/high with a compact pattern label (visible on the current chart) and returns the created drawings.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => ['type' => 'string', 'enum' => ['bullish_engulfing', 'bearish_engulfing', 'hammer', 'shooting_star', 'doji'], 'description' => 'Pattern to detect.'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'How many latest matches to return/plot. Default 1. Use the count the user requested.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw candle_marker drawings and return created drawings; false = scan only.'],
                            'source_timeframe' => ['type' => 'string', 'description' => 'Optional source timeframe to scan, e.g. "15m", "1h", "4h". Fetches the exact 300-candle window for that timeframe; the chart timeframe is NOT changed. Omit to scan the currently loaded chart timeframe candles.'],
                        ],
                        'required' => ['pattern', 'plot'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_chart_state',
                    'description' => 'Read the current chart workspace state: instrument, timeframe, available and saved custom timeframes, Levels/FVG/Blocks indicator settings and feature access, replay state, view mode (auto/free, volume, OHLC legend), drawing count and initial accessible instruments. Use before answering questions about current chart settings or when unsure of a tool argument.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => (object) [],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_timeframe',
                    'description' => 'Switch the chart timeframe immediately. Accepts standard tokens (1m, 3m, 5m, 15m, 30m, 1h, 2h, 4h, 6h, 8h, 12h, 1D, 3D, 1W) or any valid custom token (e.g. 7m, 90m, 2D, 2W, 3M, 1Y). Aliases like 60m/24h are canonicalized automatically. Use for requests like "5m chart karo", "15m pe switch karo", "timeframe change karo".',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'timeframe' => ['type' => 'string', 'description' => 'Timeframe token such as 5m, 15m, 1h, 4h, 1D, 1W, 7m, 90m, 2D.'],
                        ],
                        'required' => ['timeframe'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_custom_timeframe',
                    'description' => 'Create, save and apply a custom timeframe on the chart. Provide amount + unit (preferred: amount "7", unit "m" for 7 minutes; unit values m=minute, h=hour, d=day, w=week, M=month, Y=year), or a token like "7m", "90m", "2D", "2W", "3M", "1Y". Validates backend custom timeframe limits, saves it to the custom timeframe list and applies it immediately.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'amount' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999, 'description' => 'Whole number of units, e.g. 7 or 90.'],
                            'unit' => ['type' => 'string', 'enum' => ['m', 'h', 'd', 'w', 'M', 'Y'], 'description' => 'm minute, h hour, d day, w week, M month, Y year.'],
                            'token' => ['type' => 'string', 'description' => 'Alternative to amount+unit: a custom token such as 7m, 90m, 2D, 2W, 3M, 1Y.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_instrument',
                    'description' => 'Switch the chart to another accessible instrument. Provide a key ("symbol:123" or "dataset:45"), or a symbol code / name like "XAUUSD", "BTCUSDT", "NIFTY" — all accessible instruments are searched. If the instrument is not found or market access is denied, the tool returns an error.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'instrument' => ['type' => 'string', 'description' => 'Instrument key, symbol code or name (e.g. XAUUSD, BTCUSDT, symbol:123).'],
                        ],
                        'required' => ['instrument'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'configure_indicator',
                    'description' => 'Enable, disable or configure the live chart overlays for "levels" (SMC swing levels), "fvg" (Fair Value Gaps), "blocks" (order/breaker/rejection blocks) or "all" (all three overlays together). Use global enabled=true/false for master ON/OFF. For "Clean kro", "chart saaf karo", "sab overlays band karo", "sirf price action dikhao" call configure_indicator with indicator "all" and enabled false. Per-type style via types object: levels types STH, STL, ITH, ITL, LTH, LTL with {mark:boolean, line:boolean, color:"#rrggbb", label:"text"}; fvg types FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR, VOL_IMB with {visible:boolean, color, label}; blocks types OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR, REJECT_BULL, REJECT_BEAR with {visible, color, label}. Global options: levels greyUsed, showUsed, usedColor, usedLabel, opacity (20-100); fvg/blocks midline, unmitigatedOnly, greyUsed, showUsed, usedColor, usedLabel, fillOpacity (4-60). Use scan_* tools for finding/plotting drawings; use this tool only to control the chart overlays. This tool never deletes drawings. Returns the updated indicator settings (or each overlay status for "all") or an error if the feature is blocked for this account.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'indicator' => ['type' => 'string', 'enum' => ['levels', 'fvg', 'blocks', 'all'], 'description' => 'Which chart overlay to configure. Use "all" to turn the Levels/FVG/Blocks overlays off/on together.'],
                            'enabled' => ['type' => 'boolean', 'description' => 'Master ON/OFF for this indicator.'],
                            'types' => ['type' => 'object', 'description' => 'Per-type changes keyed by type key, e.g. {"STH":{"mark":false,"line":false,"color":"#f08080","label":"STH"}} for levels, {"FVG_BULL":{"visible":true,"color":"#089981","label":"FVG [Buy]"}} for fvg, {"OB_BULL":{"visible":false}} for blocks.', 'additionalProperties' => true],
                            'settings' => ['type' => 'object', 'description' => 'Optional nested object with global options (same names as enabled, greyUsed, showUsed, usedColor, usedLabel, opacity/fillOpacity, midline, unmitigatedOnly).', 'additionalProperties' => true],
                            'greyUsed' => ['type' => 'boolean', 'description' => 'Grey out used/mitigated zones or levels.'],
                            'showUsed' => ['type' => 'boolean', 'description' => 'Show used/mitigated zones or levels.'],
                            'usedColor' => ['type' => 'string', 'description' => 'Hex color for used/mitigated zones or levels.'],
                            'usedLabel' => ['type' => 'string', 'description' => 'Label text for used/mitigated zones or levels.'],
                            'opacity' => ['type' => 'number', 'description' => 'Levels line/mark opacity 20-100.'],
                            'fillOpacity' => ['type' => 'number', 'description' => 'FVG/blocks fill opacity 4-60.'],
                            'midline' => ['type' => 'boolean', 'description' => 'FVG/blocks: show 50% midpoint line.'],
                            'unmitigatedOnly' => ['type' => 'boolean', 'description' => 'FVG/blocks: show only unmitigated zones.'],
                        ],
                        'required' => ['indicator'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'control_replay',
                    'description' => 'Control bar-by-bar chart replay on the current instrument and timeframe. Actions: "start" (accepts at ISO UTC date/time e.g. "2026-12-24T12:00:00Z" or at_epoch unix seconds; omit both for latest available candle minus one candle; optional speed 0.25-2 where 1 = 1 candle per second and 2 = 2 candles per second; auto_play true to start playing immediately), "play", "pause", "step" (advance one candle), "set_speed" (speed 0.25-2), "exit" (return to live chart), "status". Replay feature must be enabled for the account. Returns compact replay state including cursor UTC, speed, bounds and at_end. If replay should run on another timeframe/instrument, call set_timeframe/set_instrument first.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['start', 'play', 'pause', 'step', 'set_speed', 'exit', 'status'], 'description' => 'Replay action to perform.'],
                            'at' => ['type' => 'string', 'description' => 'For action "start": ISO UTC date/time, e.g. "2026-12-24T12:00:00Z" or "2026-12-24 12:00". Interpreted as UTC when timezone is omitted. Omit to use latest available candle minus one candle.'],
                            'at_epoch' => ['type' => 'integer', 'description' => 'For action "start": alternative start time as unix timestamp in seconds.'],
                            'speed' => ['type' => 'number', 'minimum' => 0.25, 'maximum' => 2, 'description' => 'Replay speed for start/play/set_speed: 0.25-2 (1 = 1 candle/sec, 2 = 2 candles/sec). Clamped to 0.25-2.'],
                            'auto_play' => ['type' => 'boolean', 'description' => 'For action "start": true = automatically begin playback after the replay snapshot loads. Default false (paused).'],
                        ],
                        'required' => ['action'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'focus_drawing',
                    'description' => 'Select, highlight and center a drawing on the chart. Provide id from get_drawings/snapshot, or omit id and use target "latest" (newest drawing) or "latest_ai" (newest AI-created drawing).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Drawing id to focus.'],
                            'target' => ['type' => 'string', 'enum' => ['latest', 'latest_ai'], 'description' => 'Used when id is omitted.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_chart_view',
                    'description' => 'Change chart view controls: mode "auto" (auto price scale + latest candle follow) or "free" (manual price scale), jump_to_latest true to scroll to the latest candle, show_volume true/false to show/hide volume bars, show_ohlc_legend true/false to show/hide the OHLC legend. Only include fields you want to change.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'mode' => ['type' => 'string', 'enum' => ['auto', 'free'], 'description' => 'Chart scale/follow mode.'],
                            'jump_to_latest' => ['type' => 'boolean', 'description' => 'Scroll the chart to the latest candle.'],
                            'show_volume' => ['type' => 'boolean', 'description' => 'Show or hide volume bars.'],
                            'show_ohlc_legend' => ['type' => 'boolean', 'description' => 'Show or hide the OHLC legend.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'drawing_history',
                    'description' => 'Undo or redo the latest drawing edit on the chart. Use action "undo" to revert the last drawing change (create/update/delete) or "redo" to re-apply it. Returns can_undo, can_redo and drawings_count.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['undo', 'redo'], 'description' => 'History action.'],
                        ],
                        'required' => ['action'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * Return only the tools plausibly needed for the user's prompt. Normal analysis
     * chats get no tool schemas (and no tool guide), which keeps the prompt small.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitionsForPrompt(string $prompt, ?array $allowedFeatures = null): array
    {
        $text = mb_strtolower(trim($prompt));

        if ($text === '') {
            return [];
        }

        $wanted = [];

        $wantsDelete = preg_match('/(?:\bdelete\b|\bremove\b|\bclear\b|\bhat(?:a|ao|ado|o|na)?\b|\bmita(?:o|do|na)?\b|\berase\b|\bsaaf\b)/u', $text) === 1;
        $wantsUpdate = preg_match('/(?:\bupdate\b|\bmodify\b|\bedit\b|\bchange\b|\brecolou?r\b|\bmove\b|\bresize\b|\brename\b|\bbad(?:a)?l(?:o|na|do)?\b|\bcolou?r\b)/u', $text) === 1;
        $wantsCreate = preg_match('/(?:\bdraw\b|\bplot\b|\bmark\b|\bcreate\b|\badd\b|\bbana(?:o|do|na)?\b|\blaga(?:o|do|na)?\b|\blagado\b|\bpoint\b|\bannotate\b|\bhighlight\b)/u', $text) === 1;

        if ($wantsCreate
            && preg_match('/(?:\btime\s?frame\b|\btf\b|\b(?:minute|minutes|hour|hours|day|days|week|weeks|month|months|year|years)\b)/u', $text) === 1
            && preg_match('/(?:\bdraw\b|\bplot\b|\bmark\b|\blaga(?:o|do|na)?\b|\blagado\b|\bpoint\b|\bannotate\b|\bhighlight\b)/u', $text) !== 1) {
            $wantsCreate = false;
        }
        $mentionsDrawings = preg_match('/(?:\bdrawings?\b|\bmarkings?\b|\bshapes?\b|\bnotes?\b)/u', $text) === 1;
        $wantsList = $mentionsDrawings && preg_match('/(?:\bget\b|\blist\b|\bshow\b|\bdikha(?:o)?\b|\bwhat\b|\bkitne?\b|\bsee\b|\bhai\b)/u', $text) === 1;

        if ($wantsDelete) {
            $wanted[] = 'get_drawings';
            $wanted[] = 'delete_drawings';
        }

        if ($wantsUpdate) {
            $wanted[] = 'get_drawings';
            $wanted[] = 'update_drawing';
        }

        if ($wantsList) {
            $wanted[] = 'get_drawings';
        }

        if ($wantsCreate) {
            $wanted[] = 'create_drawings';
        }

        $scanMatchers = [
            'scan_fvgs' => '/(?:\bfvg\b|\bfair value gap\b|\bimbalance\b|\bimbalanc\w*\b|\bgap\b)/u',
            'scan_blocks' => '/(?:\bblocks?\b|\border blocks?\b|\bbreaker blocks?\b|\brejection blocks?\b|\bob\b|\bbb\b|\brb\b)/u',
            'scan_swings' => '/(?:\bsth\b|\bstl\b|\bith\b|\bitl\b|\blth\b|\bltl\b|\bswings?\b|\bhigher high\b|\blower low\b|\bpivot\b|\bfractal\b|\blevels?\b)/u',
            'scan_levels' => '/(?:\bsupport\b|\bresistance\b|\bs\/r\b|\bkey levels?\b|\blevels?\b)/u',
            'scan_candle_patterns' => '/(?:\bengulf\w*\b|\bhammer\b|\bshooting star\b|\bdoji\b|\bcandle patterns?\b|\bcandlestick\b|\bpatterns?\b)/u',
        ];

        $scanWanted = false;

        foreach ($scanMatchers as $tool => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $wanted[] = $tool;
                $scanWanted = true;
            }
        }

        $mentionsTimeframe = preg_match('/(?:\btime\s?frame\b|\btf\b|\b(?:minute|minutes|min|mins|hour|hours|hr|hrs|day|days|daily|week|weeks|weekly|month|months|monthly|year|years|yearly)\s+(?:chart|timeframe)\b|\b(?:chart|tf)\s+(?:ko\s+)?(?:change|switch|set|badal|badlo|karo)\b|(?<![\w])\d{1,4}\s*(?:m|min|mins|minute|minutes|h|hr|hrs|hour|hours|d|day|days|w|wk|weeks?|month|months|y|yr|years?)(?![\w]))/u', $text) === 1;
        $wantsTimeframeControl = preg_match('/(?:\bswitch\b|\bchange\b|\bset\b|\bbadal\b|\bbadlo\b|\bkhol\b|\bkholo\b|\ble\s*jao\b|\bpe\s*le\s*jao\b|\bchart\s+karo\b|\btime\s?frame\s+(?:pe\s+)?(?:karo|set\s+karo)\b)/u', $text) === 1;
        $isMarkingWorkflow = $wantsCreate || $scanWanted;
        $wantsCustomTimeframe = $mentionsTimeframe && preg_match('/(?:\bcustom\b|\bapna\b|\bapni\b|\bcustomi[sz]ed\b|\bsave\b|\bcreate\b|\bnew\b|\bnaya\b|\bnayi\b|\bbana(?:o|do|na)?\b|\bbanao\b)/u', $text) === 1;
        $instrumentVerb = preg_match('/(?:\bswitch\b|\bchange\b|\bset\b|\bselect\b|\bopen\b|\bload\b|\bkhol\b|\bkholo\b|\bbadal\b|\bbadlo\b|\ble\s*jao\b|\bpe\s*jao\b|\bpar\s*jao\b|\bpe\s*le\s*jao\b|\bwapas\b|\bback\b|\breturn\b)/u', $text) === 1;
        $instrumentNoun = preg_match('/(?:\b(?:instrument|symbol|pair|asset|stock|coin|market)\b|\bchart\b|\b[a-z0-9]{2,}(?:usd|usdt|usdc|inr|eur|gbp|jpy|btc|eth)\b|\b(?:xauusd|nifty|banknifty|sensex|nasdaq|dow|spx|sbin|reliance|gold|silver|crude|oil|solana|doge|ripple)\b)/u', $text) === 1;
        $mentionsInstrument = $instrumentVerb && $instrumentNoun;
        $mentionsIndicator = preg_match('/(?:\blevels?\b|\bindicators?\b|\boverlays?\b|\bfvg\b|\bfair value gap\b|\bimbalanc\w*\b|\bblocks?\b|\border blocks?\b|\bbreaker blocks?\b|\brejection blocks?\b|\bvol(?:ume)?\s*imbalance\b)/u', $text) === 1;
        $wantsIndicatorAction = preg_match('/(?:\bon\b|\boff\b|\benable\b|\bdisable\b|\benabled\b|\bdisabled\b|\bshow\b|\bhide\b|\btoggle\b|\bdikha(?:o|do|na)?\b|\bchhupa(?:o|do|na)?\b|\bband\b|\bbandh\b|\bkhol\b|\bkholo\b|\bchalu\b|\bhata(?:o|do|na)?\b|\bremove\b|\bclear\b|\bconfigure\b|\bconfig\b|\bsettings?\b|\bcolou?r\b|\blabel\b|\bfilter\b|\bopacity\b|\bmidline\b|\bunmitigated\b|\bused\b|\bsirf\b|\bonly\b|\breset\b|\bset\b)/u', $text) === 1;
        $wantsOverlayClean = preg_match('/(?:\bclean\b|\bsaaf\b|\bsafai\b|\boverlays?\b.*\b(?:off|band|bandh|hata(?:o|do|na)?|hide|chhupa(?:o|do)?|disable|clear|clean)\b|\b(?:off|band|bandh|hata(?:o|do|na)?|hide|chhupa(?:o|do)?|disable|clear|clean)\b.*\b(?:overlays?|indicators?|sab)\b|\bsab\s+(?:band|off|hata(?:o|do|na)?|chhupa(?:o|do)?)\b|\bsirf\s+(?:candles?|price\s*action)\b|\b(?:candles?|price\s*action)\s+only\b|\bprice\s*action\s+dikha(?:o|do)?\b)/u', $text) === 1;
        $wantsIndicatorConfig = ($mentionsIndicator && $wantsIndicatorAction) || $wantsOverlayClean;
        $wantsReplay = preg_match('/(?:\breplay\b|\brewind\b|\bbar[\s-]by[\s-]bar\b|\bcandle[\s-]by[\s-]candle\b)/u', $text) === 1;
        $wantsView = preg_match('/(?:\bview\s*mode\b|\bauto\s*mode\b|\bfree\s*mode\b|\bauto\s*scale\b|\bjump\s+to\s+latest\b|\bgo\s+to\s+latest\b|\b(?:jump|go|le\s*jao|pe\s*jao|par\s*jao)\b.*\blatest\b|\b(?:volume|ohlc|legend)\b.*\b(?:show|hide|on|off|enable|disable|toggle|dikha(?:o|do)?|chhupa(?:o|do)?|band|chalu|khol|kholo|hatao)\b|\b(?:show|hide|on|off|enable|disable|toggle|dikha(?:o|do)?|chhupa(?:o|do)?|band|chalu|khol|kholo|hatao)\b.*\b(?:volume|ohlc|legend)\b)/u', $text) === 1;
        $wantsDrawingHistory = preg_match('/(?:\bundo\b|\bredo\b|\bctrl\s*\+\s*z\b|\bwapas\s+lao\b|\brestore\b.*\bdrawing\b|\bdrawing\b.*\brestore\b)/u', $text) === 1;
        $wantsFocusDrawing = preg_match('/(?:\b(?:focus|center|centre|zoom|select)\b.*\b(?:drawings?|markings?|shapes?)\b|\b(?:drawings?|markings?|shapes?)\b.*\b(?:focus|center|centre|zoom|select)\b|\bhighlight\b.*\b(?:drawings?|markings?)\b|\b(?:drawings?|markings?)\b.*\bhighlight\b)/u', $text) === 1;
        $wantsState = preg_match('/(?:\bchart\s+state\b|\bcurrent\s+(?:chart\s+)?(?:state|settings?|timeframe|instrument|indicator|replay|view)\b|\b(?:kya|what|which|kaunsa|kitne)\b.*\b(?:on|enabled|active|settings?|state|timeframe|timeframes|instrument|instruments|indicators?|replay|levels|fvg|blocks|custom)\b|\bavailable\s+(?:timeframes?|instruments?)\b|\btimeframes?\s+(?:list|options?|available)\b|\b(?:status|configured)\b)/u', $text) === 1;

        if ($wantsState) {
            $wanted[] = 'get_chart_state';
        }

        if ($mentionsTimeframe && (! $isMarkingWorkflow || $wantsTimeframeControl)) {
            $wanted[] = $wantsCustomTimeframe ? 'set_custom_timeframe' : 'set_timeframe';
        }

        if ($isMarkingWorkflow && $mentionsTimeframe) {
            $wanted[] = 'configure_indicator';
        }

        if ($mentionsInstrument) {
            $wanted[] = 'set_instrument';
        }

        if ($wantsIndicatorConfig) {
            $wanted[] = 'configure_indicator';
        }

        if ($wantsReplay) {
            $wanted[] = 'control_replay';
        }

        if ($wantsView) {
            $wanted[] = 'set_chart_view';
        }

        if ($wantsDrawingHistory) {
            $wanted[] = 'drawing_history';
        }

        if ($wantsFocusDrawing) {
            $wanted[] = 'focus_drawing';
        }

        $wanted = array_values(array_unique($wanted));

        if ($wanted === []) {
            return [];
        }

        $featureRequirements = [
            'scan_fvgs' => 'fvg',
            'scan_blocks' => 'blocks',
            'scan_swings' => 'levels',
            'scan_levels' => 'levels',
            'control_replay' => 'replay',
        ];

        return array_values(array_filter(
            self::definitions(),
            function (array $definition) use ($wanted, $allowedFeatures, $featureRequirements): bool {
                $name = $definition['function']['name'] ?? '';

                if (! in_array($name, $wanted, true)) {
                    return false;
                }

                $requiredFeature = $featureRequirements[$name] ?? null;

                if ($requiredFeature !== null && is_array($allowedFeatures) && ! in_array($requiredFeature, $allowedFeatures, true)) {
                    return false;
                }

                return true;
            },
        ));
    }

    public static function systemGuide(): string
    {
        return implode("\n", [
            '## Chart tools — you CAN plot, modify, scan, switch timeframe/instrument, configure indicators, control replay and change chart view',
            'You are connected to the chart through tools. Whenever the user asks to mark, plot, scan, remove, change, recolor, move or modify anything on the chart, or to change timeframe/instrument/custom timeframe, configure/clean Levels/FVG/Blocks/overlays, control replay or change chart view, you MUST call the tools instead of only describing it. After tool results come back, confirm briefly what you actually did using the returned tool names and values. NEVER say "Done" or claim an overlay/setting changed unless a tool result in this turn shows ok:true with that state; if no tool was called, explicitly say nothing was changed.',
            '- Prefer built-in tools first: fvg_zone, candle_marker, horizontal_line, trend_line, rectangle, long_position, short_position, fib_retracement, price_range, pin_point, text, circle, vertical_line, brush.',
            '- Deterministic scanners are the ONLY data source for markings — ALWAYS call them instead of scanning candles mentally or inventing coordinates: scan_fvgs for FVG/imbalance/IFVG, scan_blocks for order blocks/breakers/rejection blocks, scan_swings for STH/STL/ITH/ITL/LTH/LTL/swing levels, scan_levels for key support & resistance, scan_candle_patterns for bullish/bearish engulfing, hammer, shooting star and doji. They run the EXACT same MQL-parity algorithms as the chart overlays (Levels, FVG, Blocks) on the exact chart candle window (current loaded chart candles for the current timeframe; exact 300-candle server window for another source_timeframe), so their prices, types, times and zones match the chart tools. NEVER use create_drawings manually to guess indicator levels/zones — use the scanner with plot:true. Set plot:true when the user asks to mark/plot on the chart; plot:false only for scan-only questions. These tools return exact values and created drawings; summarize the exact returned values and do NOT redraw duplicates. If a scanner returns found:0 or fewer than requested, report the exact found count and filters honestly instead of inventing levels.',
            '- Feature permissions are mandatory: Levels permission (STH/STL/ITH/ITL/LTH/LTL and key R/S levels) is required for scan_swings and scan_levels; FVG permission is required for scan_fvgs; Blocks permission is required for scan_blocks; Replay permission is required for control_replay. The chart snapshot shows `Levels/FVG/Blocks: ... blocked for this account` and `Replay: blocked for this account`. If the user asks for a feature that is blocked for their account, REFUSE that part politely in Hinglish (e.g. "Levels feature aapke account ke liye enabled nahi hai, isliye main STH/STL marking nahi kar sakta.") and do NOT call the related scanner/workspace tool or bypass it with manual create_drawings. Never show or derive blocked-feature values from candles/snapshot, and never suggest turning a blocked feature on via chart controls or by saying "FVG on karo" — explain that permission is missing (an admin can enable it from Traders permissions). If a tool result contains a permission error like "FVG feature is not enabled for this account", treat it as final: report the missing permission honestly, do not retry with another marking tool, and do not plot anything for that restricted feature.',
            '- Multi-timeframe scanning: every scanner accepts optional `source_timeframe` (e.g. "5m", "10m", "15m", "1h", "4h", "1D"). For another timeframe it fetches the exact 300-candle window from the server and runs the exact chart algorithm (same as switching the chart to that timeframe) while the chart stays on its current timeframe and timeframe-change tools are NOT called. For the current timeframe it runs on the same loaded chart candles as the chart overlays, so results match the visible chart exactly. NEVER use set_timeframe to fulfill a multi-timeframe marking request unless the user explicitly asks to change the chart timeframe. Plotted scanner drawings are visible on the current chart (do not restrict them to the source timeframe); labels include the source timeframe suffix for cross-timeframe markings.',
            '- Example complex request: "1H candle ka STH/STL mark karo aur 15m ki FVG mark karo 1m chart pe" → keep the chart on 1m (do NOT call set_timeframe), keep overlays OFF (if Levels/FVG/Blocks are ON, call configure_indicator indicator:"all", enabled:false first; if already OFF do not touch them), then call scan_swings({kind:"both", types:["STH","STL"], count:3, source_timeframe:"1h", plot:true}) and scan_fvgs({direction:"any", count:1, source_timeframe:"15m", plot:true}). The chart remains clean (no overlay clutter) and only exact drawing markings appear. Summarize the source timeframe and the exact returned type/price/zone values.',
            '- Anchor times MUST be exact unix timestamps in seconds copied verbatim from the first column (`time_epoch`) of the snapshot candles table (or `time_epoch` in the latest/visible lines). Never calculate epoch from dates yourself and never invent timestamps. Anchor prices MUST be realistic numbers from the snapshot or very near the requested level — never invent random prices.',
            '- fvg_zone: 2 anchors = opposite corners of the exact imbalance gap between candle 1 and candle 3. Bearish FVG (candle1.low > candle3.high): [{time: candle1.time, price: candle1.low}, {time: candle3.time, price: candle3.high}]. Bullish FVG (candle1.high < candle3.low): [{time: candle1.time, price: candle1.high}, {time: candle3.time, price: candle3.low}]. Never use candle highs/lows of the middle candle or the full displacement range for the gap edges. settings.direction must be "bearish" or "bullish"; settings.label short text such as "Bearish FVG 3644.3-3643.6".',
            '- candle_marker: 1 anchor {time: candleTime, price: candleHigh/low/close}. settings.direction "bullish", "bearish" or "neutral"; settings.pattern e.g. "bullish_engulfing" or "hammer"; settings.label short text.',
            '- horizontal_line: 1 anchor {time: latestCandleTime, price: level}. Put the label in settings.text (e.g. "STH 3650.5" or "Support 3620") plus settings.color and settings.width if useful.',
            '- long_position / short_position: 3 anchors in order [entry, target, stop]. Use the latest candle time for entry and a future timestamp roughly 10-20 candles ahead of the latest candle for target and stop.',
            '- trend_line, rectangle, circle, fib_retracement, price_range: 2 anchors. pin_point, text, vertical_line, candle_marker, horizontal_line: 1 anchor. text requires settings.text. long_position/short_position: 3 anchors.',
            '- STH/STL/swing/Levels requests: call scan_swings with the user timeframe as source_timeframe (do NOT switch chart timeframe), types equal to exactly what the user named (e.g. STH/STL → kind:"both", types:["STH","STL"]; ITH → types:["ITH"]; all chart Levels / generic "Levels mark karo" / "<TF> ke levels mark karo" → types:["STH","STL","ITH","ITL","LTH","LTL"], kind:"both"), count = requested number per side (up to 50; default 3), include_broken:true unless the user asks only active/unbroken levels, and plot:true when marking. Reply with the exact returned type, price and time/broken status — never rename a returned ITH/LTH as STH or change a price. Use scan_levels ONLY for key support/resistance / S-R requests (call with count_per_side and plot:true; also supports source_timeframe; derived from exact chart Levels data near current price). Candle pattern requests (bullish engulfing etc.): call scan_candle_patterns with the matching pattern, count and plot:true (also supports source_timeframe). Blocks/order block/breaker/rejection requests: call scan_blocks with types (omit for chart-default OB + Breaker; use REJECT_BULL/REJECT_BEAR only when rejection/wick blocks asked), direction, count, unused_only:true only when unmitigated/open blocks asked, source_timeframe and plot:true. Summarize the exact levels/blocks returned by the scanner.',
            '- FVG/imbalance requests: call scan_fvgs with the user timeframe as source_timeframe (do NOT switch chart timeframe), direction, types (omit for chart-default standard + inversion FVG; include VOL_IMB only if the user asks for volume imbalance), count = the exact number the user asked for (up to 50; e.g. "10 FVG" → count:10), and plot:true when marking. unused_only:false (default) matches the chart FVG overlay by including mitigated/used zones too (used standard FVGs render grey); set unused_only:true only when the user asks for unused/unmitigated/open FVG. For "latest unused FVG mark karo" use scan_fvgs({direction:"any", count:1, unused_only:true, plot:true}). The returned zones are exact chart FVG values (type, direction, top, bottom, mid/CE, start/end times, mitigated/used) — use those exact numbers in your reply. If found:0 or fewer than requested, state the exact found count and filters honestly. Only use create_drawings manually for an FVG when the user supplies custom coordinates independent of the scan.',
            '- Clean-chart multi-timeframe marking: when the user asks to mark levels/zones using drawings while keeping the chart clean, ensure Levels/FVG/Blocks overlays are OFF (call configure_indicator indicator:"all", enabled:false if any overlay is currently ON; if all are already OFF, skip the call). Never enable overlays as part of a multi-timeframe marking request. Keep chart timeframe unchanged; plot only drawings via scan_* plot:true.',
            '- To remove or modify a drawing: if its id is already in the snapshot drawings, use it directly; otherwise call get_drawings first. For relative requests ("last wali hatao", "usko red karo", "label change karo", "neeche shift karo"), use the id or delete_drawings scope "latest" / update_drawing target "latest"; never create a duplicate. Use delete_drawings scope "all" only when the user explicitly asks to clear/remove ALL drawings, and scope "ai" only when they ask to remove all AI/bot drawings.',
            '- update_drawing.patch.points must be the complete replacement anchor list for that tool. patch.settings is merged with existing settings.',
            '- AI marking labels/text MUST always be short and compact (max ~22 characters): e.g. "STH 3662.637", "STL 3582.574 1h", "15m 3635.745-3633.524", "R 3639.907", "Bull Engulf". NEVER write long sentences, dates/times, repeated words or "Bullish FVG · Bullish FVG ..." style labels on drawings. Scanners already generate compact labels — keep manual create_drawings/update_drawing labels/text equally compact.',
            '- Right-edge extension: ALL AI line/zone markings must extend to the right edge — ALWAYS set settings.extendRight:true on horizontal_line, rectangle and fvg_zone (scanner tools already do this automatically; never set extendRight:false on AI markings).',
            '- If a tool result has ok:false or an error, read the error, fix the arguments and retry once when possible; otherwise explain briefly in Hinglish what failed.',
            '- Workspace tools — use them whenever the user asks to change the chart, never just describe:',
            '- get_chart_state: read current instrument, timeframe, available/saved custom timeframes, Levels/FVG/Blocks indicator settings and feature access, replay state, view mode and initial accessible instruments. Use it for state questions like "kya levels on hai", "current timeframe kya hai", "available timeframes batao".',
            '- set_timeframe: switch chart timeframe immediately. Use standard tokens (1m, 3m, 5m, 15m, 30m, 1h, 2h, 4h, 6h, 8h, 12h, 1D, 3D, 1W) or valid custom tokens like 7m, 90m, 2D. Use for "5m chart karo", "15m pe switch karo", "timeframe change karo".',
            '- set_custom_timeframe: create/save/apply a custom timeframe from amount + unit (m minute, h hour, d day, w week, M month, Y year) or token (7m, 90m, 2D, 2W, 3M, 1Y). It validates server limits, saves it to saved custom timeframes and applies immediately. Use for "custom timeframe 7m banao/set karo".',
            '- set_instrument: switch chart to another accessible instrument by key ("symbol:123") or code/name search (XAUUSD, BTCUSDT, NIFTY, dataset name). It searches all accessible instruments; not found or market access denied returns an error — report honestly.',
            '- configure_indicator: control live chart overlays for indicator "levels", "fvg", "blocks" or "all". Global enabled true/false = master ON/OFF. Per-type styles via types: levels types STH, STL, ITH, ITL, LTH, LTL each {mark:boolean, line:boolean, color:"#rrggbb", label:"text"}; fvg types FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR, VOL_IMB each {visible:boolean, color, label}; blocks types OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR, REJECT_BULL, REJECT_BEAR each {visible, color, label}. Global options: levels greyUsed, showUsed, usedColor, usedLabel, opacity (20-100); fvg/blocks midline, unmitigatedOnly, greyUsed, showUsed, usedColor, usedLabel, fillOpacity (4-60). For "levels on karo", "FVG band karo", "blocks dikhao", color/label/filter changes use configure_indicator. For "Clean kro", "chart saaf karo", "sab overlays band karo", "overlays off karo", "sirf candles/price action dikhao" call configure_indicator with indicator:"all" and enabled:false (or enabled:true for "sab overlays on karo"); this only turns Levels/FVG/Blocks overlays off/on and never deletes drawings — use delete_drawings only when the user explicitly asks to remove drawings/markings. Use scan_* tools for finding/plotting drawings; configure_indicator only controls live overlays. If blocked for account the tool returns error — tell the user honestly. After a configure_indicator result, confirm the exact enabled flags returned by the tool; never say an overlay is OFF unless the result shows enabled:false.',
            '- control_replay: action start|play|pause|step|set_speed|exit|status. "start" accepts at (ISO UTC like 2026-12-24T12:00:00Z) or at_epoch unix seconds; omit both for latest available candle minus one candle; optional speed 0.25-2 (1 = 1 candle/sec, 2 = 2 candles/sec) and auto_play true to play immediately. step advances one candle; set_speed changes speed; exit returns to live chart. Replay uses current instrument+timeframe; if the user asks replay on another timeframe/instrument, call set_timeframe/set_instrument first, then start replay. Feature blocked returns error.',
            '- set_chart_view: mode "auto" or "free" (price scale/latest follow), jump_to_latest true, show_volume true/false, show_ohlc_legend true/false. Use for auto/free mode, "latest candle pe le jao", volume or OHLC legend show/hide.',
            '- focus_drawing: id or target "latest"/"latest_ai" to select, highlight and center a drawing on the chart.',
            '- drawing_history: action "undo" or "redo" for the latest drawing edit.',
            '- After chart actions succeed, summarize what was plotted/changed/removed with key prices or zone edges and source timeframe when relevant, and invite the next adjustment. Never claim an action succeeded unless the tool result says ok:true; if no tool was called this turn, say clearly that nothing was changed.',
        ]);
    }
}
