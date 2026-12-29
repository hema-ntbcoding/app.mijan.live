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
                    'description' => 'Plot one or more markings on the user chart as a single undoable group. Supports ALL 14 built-in drawing tools with their full customization settings: trend_line, horizontal_line, vertical_line, price_range, long_position, short_position, fib_retracement, rectangle, circle (ellipse), brush (pencil), pin_point, fvg_zone, candle_marker, text. Use built-in tools first. Common tools: fvg_zone (2 anchors = opposite corners of the exact imbalance gap: bearish [{time:candle1.time, price:candle1.low}, {time:candle3.time, price:candle3.high}], bullish [{time:candle1.time, price:candle1.high}, {time:candle3.time, price:candle3.low}]; settings.direction bullish|bearish, settings.label, settings.fill, settings.color, settings.width, settings.extendRight, settings.fillOpacity, settings.midline), candle_marker (1 anchor at candle time + price; settings.direction bullish|bearish|neutral, settings.pattern, settings.label, settings.color, settings.width), horizontal_line / vertical_line (1 anchor; settings.text, settings.textAlign left|center|right, settings.color, settings.width), trend_line (2 anchors; color, width), rectangle (2 anchors; settings.fill, extendLeft, extendRight, showPriceLabels, color, width), circle (2 anchors; color, width, fill), long_position and short_position (3 anchors: entry, target, stop; settings.qty, leverage, amount, slMode points|percent|amount, tpMode, showLabels, showAxisLabels, color), fib_retracement (2 anchors; settings.fibLevels custom ratios array 1-24 values, fill, color), price_range (2 anchors; settings.autoColor, showDiagonal, showLabel, labelPosition top|inside|bottom, label, showPercent, showPoints, showPriceDiff, showBars, showDuration, fill, color, width), pin_point (1 anchor; settings.text, textAlign, showPrice, showDate, showTime, labelBg, labelPosition top|right|bottom|left, showHLine, showVLine, hLineColor, vLineColor, color, width), text (1 anchor; settings.text required 1-200 chars, fontSize 10-32, color), brush (2-400 anchors; color, width). Anchor times MUST be unix timestamps in seconds from the snapshot candles (time_epoch). Anchor prices MUST be realistic numeric prices from the snapshot near the requested levels. Optional top-level label (max 120 chars) is drawing metadata. Keep AI-generated marking labels/text compact (max ~22 chars, e.g. "STH 3662.637", "FVG 15m 3635.745-3633.524", "Bull Engulf"), but preserve exact user-provided text/labels and custom settings. Do not force extendRight:true when the user explicitly asks false or wants an existing/custom style copied; when unspecified, default extendRight true for horizontal_line, rectangle and fvg_zone so AI markings extend right.',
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
                                            'maxItems' => 400,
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
                                            'description' => 'Tool style/options object. Examples: color "#10b981", width 2, fill true, direction "bullish", pattern "bullish_engulfing", label "15m 3635.745-3633.524", text "R 3639.907", extendRight true, showPriceLabels true. Default extendRight true for new horizontal_line, rectangle and fvg_zone when extendRight is not specified, but honor explicit extendRight:false and any copied/custom settings. Keep AI-generated label/text compact (<=22 chars) unless the user supplies exact text.',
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
                    'description' => 'Modify any existing drawing of any built-in tool: move or resize anchors (patch.points), change colors/styles/options (patch.settings, merged with existing settings), rename its label (patch.label, max 120 chars) or timeframe. Any setting supported by that tool can be updated (color, width, fill, text, textAlign, fontSize, extendLeft/extendRight, showPriceLabels, fibLevels, qty/leverage/amount/slMode/tpMode/showLabels/showAxisLabels, range flags, pin flags/colors/position, fvg/blocks direction/label/fillOpacity/midline, candle marker direction/pattern/label, locked). Identify it with id from get_drawings or the snapshot, or omit id and use target "latest" (newest drawing) or "latest_ai" (newest AI-created drawing). Keep AI-generated labels compact, preserve exact user-requested text/settings, and never force extendRight back to true if the user asks false or the existing drawing uses false.',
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
                                    'settings' => ['type' => 'object', 'description' => 'Settings to merge into the existing style/options (color hex, width, fill, label, direction, pattern, text, extendRight, etc). Preserve existing/custom settings and explicit extendRight:false; never force extendRight back to true. Keep AI-generated label/text compact (<=22 chars) unless the user supplies exact text.', 'additionalProperties' => true],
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
                    'description' => 'Deterministically detect Fair Value Gaps / imbalances using the EXACT MQL-parity chart FVG algorithm (same as the chart FVG overlay: 3-candle BISI/SIBI, Volume Imbalance, ray-traced mitigation, inversion IFVG support/resistance flip and 50% CE) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for FVG/imbalance scan or marking requests — never scan candles mentally and never invent gap coordinates; returned top/bottom/MID/time/type values are exact chart values. When types is omitted it uses the account\'s saved FVG customization visible types (chart default: standard FVG_BULL/FVG_BEAR + inversion IFVG_BULL/IFVG_BEAR; VOL_IMB opt-in); plotted drawings follow the saved FVG customization (type colors/labels, grey used styling, showUsed/unmitigatedOnly, fillOpacity and midline). By default it includes mitigated/used zones too unless the saved customization hides used zones; set unused_only:true only when the user asks for unused/unmitigated FVGs, which skips mitigated zones and already-marked overlapping zones. Supports multi-timeframe scanning: pass source_timeframe (e.g. "10m", "5m", "15m", "1h") to scan that timeframe while the chart stays on its current timeframe. count accepts up to 50 and MUST equal the number the user asked for (e.g. user asks 10 FVG → count:10). When plot=true it directly draws the selected zones as fvg_zone drawings with exact coordinates, compact labels and extendRight:true (visible on the current chart) and returns the created drawing ids — do not call create_drawings again for the same zones. Requires FVG feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw FVG manually.',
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
                    'description' => 'Deterministically detect institutional blocks using the EXACT MQL-parity chart Blocks algorithm (same as the chart Blocks overlay: validated Order Blocks OB_BULL/OB_BEAR, breaker inversions BREAKER_BULL/BREAKER_BEAR, rejection wick blocks REJECT_BULL/REJECT_BEAR, ray-traced mitigation and 50% mean threshold) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for blocks / order block / breaker block / rejection block marking requests — never invent block coordinates; returned top/bottom/mid/time/type values are exact chart values. When types is omitted it uses the account\'s saved Blocks customization visible types (chart default: OB + Breaker; REJECT opt-in); plotted drawings follow the saved Blocks customization (type colors/labels, grey used styling, showUsed/unmitigatedOnly, fillOpacity and midline). By default it includes mitigated/used zones too unless the saved customization hides used zones; set unused_only:true only when the user asks for unmitigated/open blocks. Supports multi-timeframe via source_timeframe while the chart stays on its current timeframe. count accepts up to 50 and should equal the requested number. When plot=true it draws exact zones as fvg_zone drawings with compact labels and extendRight:true and returns created drawing ids — do not redraw them. Requires Blocks feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw blocks manually.',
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
                    'description' => 'Deterministically detect SMC swing levels using the EXACT chart Levels algorithm (same MQL-parity engine as the chart Levels overlay: raw fractals → strict high/low alternation → STH/STL → ITH/ITL promotion → LTH/LTL macro promotion, plus mitigation time and broken/used status) over the currently loaded chart candles or the exact 300-candle server window for source_timeframe. ALWAYS use this tool for STH/STL/ITH/ITL/LTH/LTL/swing-high/swing-low requests AND for generic "Levels" / "chart Levels" / "<timeframe> ke levels mark karo" requests (the chart Levels indicator) — never guess from raw candles; returned type, price, time and broken status are exact chart Levels values. kind high defaults to STH only, low to STL only, both to STH+STL; pass types explicitly for promoted tiers or all Levels types (e.g. ["STH","STL","ITH","ITL","LTH","LTL"]; for generic "Levels mark karo" use all six). Plotted output always follows the account\'s saved Levels customization: types with mark and/or line disabled are skipped as configured, mark creates candle_marker dots/labels, line creates horizontal_line levels, and custom type colors/labels plus greyUsed/showUsed/usedColor/usedLabel are applied automatically. Supports multi-timeframe scanning via source_timeframe (e.g. "1h", "4h", "15m", "1D") while the chart stays on its current timeframe. count accepts up to 50 per side and should equal the requested number. When plot=true it directly draws horizontal lines at the exact levels with compact type+price labels and extendRight:true (visible on the current chart) and returns created drawings — do not redraw manually. Requires Levels feature permission for this account; if the feature is blocked the tool returns a permission error — refuse that request honestly and never draw these levels manually.',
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
                    'description' => 'Read the current chart workspace state: instrument, timeframe, candle type (time/ticks/range) with limits/presets/saved custom ticks and range sizes, canvas settings (timer/spread/ask/bid, candle colors, presets), available and saved custom timeframes, Levels/FVG/Blocks indicator settings and feature access, replay state, view state (auto/free, jump/scrolled_back, volume, OHLC legend, fullscreen), accessible instrument filters (market types/sources), drawing count and initial accessible instruments. Use before answering questions about current chart settings or when unsure of a tool argument.',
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
                    'description' => 'Create, save, apply or remove a saved custom timeframe on the chart. Provide amount + unit (preferred: amount "7", unit "m" for 7 minutes; unit values m=minute, h=hour, d=day, w=week, M=month, Y=year), or a token like "7m", "90m", "2D", "2W", "3M", "1Y". Validates backend custom timeframe limits, saves it to the custom timeframe list and applies it immediately. To remove a saved custom timeframe from the "Your custom" list without changing the chart, pass token plus remove_saved:true.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'amount' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999, 'description' => 'Whole number of units, e.g. 7 or 90.'],
                            'unit' => ['type' => 'string', 'enum' => ['m', 'h', 'd', 'w', 'M', 'Y'], 'description' => 'm minute, h hour, d day, w week, M month, Y year.'],
                            'token' => ['type' => 'string', 'description' => 'Alternative to amount+unit: a custom token such as 7m, 90m, 2D, 2W, 3M, 1Y.'],
                            'remove_saved' => ['type' => 'boolean', 'description' => 'True to remove token from the saved custom timeframe list without applying it.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_candle_type',
                    'description' => 'Switch the chart candle type: "time" (standard timeframe candles), "ticks" (fixed number of raw broker ticks per candle), or "range" (fixed price-distance range candles). Also controls saved custom tick/range sizes (the "Your custom" lists in the timeframe picker). For ticks pass size (integer ticks per candle, e.g. 75; allowed min/max from get_chart_state.candle_type_details.ticks). For range pass either range_multiplier (preset multiplier like 0.5, 1, 2, 5, 10) or size (price distance from get_chart_state.candle_type_details.range min-max). Custom non-preset sizes are saved automatically unless save:false; pass save:true to save any size. To remove a saved custom size, pass type plus size and remove_saved:true. Switching to ticks/range exits active replay (same as chart UI). Use set_timeframe for time timeframes like 5m/1h/1D.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['time', 'ticks', 'range'], 'description' => 'Chart candle type: time, ticks or range.'],
                            'size' => ['type' => 'number', 'description' => 'Ticks per candle (integer) for ticks, or price distance for range.'],
                            'ticks' => ['type' => 'integer', 'description' => 'Alias for size when type is ticks.'],
                            'range_multiplier' => ['type' => 'number', 'description' => 'For range: multiplier of the instrument auto base range (preset style, e.g. 0.5, 1, 2, 5, 10).'],
                            'save' => ['type' => 'boolean', 'description' => 'Save the custom size to saved custom ticks/ranges (default: auto-save non-preset sizes).'],
                            'remove_saved' => ['type' => 'boolean', 'description' => 'True to remove size from saved custom ticks/ranges without changing the current chart.'],
                        ],
                        'required' => ['type'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'set_instrument',
                    'description' => 'Switch the chart to another accessible instrument. Provide a key ("symbol:123" or "dataset:45"), or a symbol code / name like "XAUUSD", "BTCUSDT", "NIFTY" — all accessible instruments are searched. Optional source (provider code like binance, custom) and type (market type like forex, metal, crypto, index, synthetic, equity, futures, commodity, currency) filters match the instrument picker provider/market-type chips and disambiguate duplicate codes across providers. If not found or market access is denied, the tool returns an error.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'instrument' => ['type' => 'string', 'description' => 'Instrument key, symbol code or name (e.g. XAUUSD, BTCUSDT, symbol:123).'],
                            'source' => ['type' => 'string', 'description' => 'Optional provider/source filter chip key (e.g. binance, custom). See get_chart_state.instrument_filters.sources.'],
                            'type' => ['type' => 'string', 'description' => 'Optional market type filter (forex, metal, crypto, index, synthetic, equity, futures, options, commodity, currency).'],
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
                    'description' => 'Enable, disable or configure the live chart overlays for "levels" (SMC swing levels), "fvg" (Fair Value Gaps), "blocks" (order/breaker/rejection blocks) or "all" (all three overlays together). Use global enabled=true/false for master ON/OFF. For "Clean kro", "chart saaf karo", "sab overlays band karo", "sirf price action dikhao" call configure_indicator with indicator "all" and enabled false. Per-type style via types object: levels types STH, STL, ITH, ITL, LTH, LTL with {mark:boolean, line:boolean, color:"#rrggbb", label:"text"}; fvg types FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR, VOL_IMB with {visible:boolean, color, label}; blocks types OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR, REJECT_BULL, REJECT_BEAR with {visible, color, label}. Global options: levels greyUsed, showUsed, usedColor, usedLabel, opacity (20-100); fvg/blocks midline, unmitigatedOnly, greyUsed, showUsed, usedColor, usedLabel, fillOpacity (4-60). Use scan_* tools for finding/plotting drawings; use this tool only to control the chart overlays. This tool never deletes drawings. Returns the updated indicator settings (or each overlay status for "all") or an error if the feature is blocked for this account. Pass reset:true (optionally with enabled true/false or other fields) to restore the same defaults as the panel Reset button; for indicator "all", reset:true resets Levels/FVG/Blocks defaults.',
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
                            'reset' => ['type' => 'boolean', 'description' => 'Reset the selected indicator (or all three when indicator is "all") to defaults before applying any other supplied fields.'],
                        ],
                        'required' => ['indicator'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'configure_canvas',
                    'description' => 'Control the Canvas settings panel exactly like the header settings icon: live quote overlays show_timer (candle countdown/progress), show_spread (bid-ask spread), show_ask (ask line/axis tag), show_bid (bid line/axis tag), candle colors up_color/down_color (hex #rrggbb; wicks and volume bars follow), preset candle color pair (classic, mint, ocean, violet), and reset:true to restore defaults. Only include the fields to change. Changes persist on this device and apply immediately.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'show_timer' => ['type' => 'boolean', 'description' => 'Show/hide candle timer ring + time left.'],
                            'show_spread' => ['type' => 'boolean', 'description' => 'Show/hide live bid-ask spread in the quote card.'],
                            'show_ask' => ['type' => 'boolean', 'description' => 'Show/hide green ask price line and axis tag.'],
                            'show_bid' => ['type' => 'boolean', 'description' => 'Show/hide red bid price line and axis tag.'],
                            'up_color' => ['type' => 'string', 'description' => 'Bullish candle/wick/volume color hex (#rrggbb).'],
                            'down_color' => ['type' => 'string', 'description' => 'Bearish candle/wick/volume color hex (#rrggbb).'],
                            'preset' => ['type' => 'string', 'enum' => ['classic', 'mint', 'ocean', 'violet'], 'description' => 'Apply a candle color preset pair.'],
                            'reset' => ['type' => 'boolean', 'description' => 'Reset canvas settings to defaults before applying any other fields.'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'control_replay',
                    'description' => 'Control bar-by-bar chart replay on the current instrument and timeframe. Actions: "start" (accepts at ISO UTC date/time e.g. "2026-12-24T12:00:00Z", at_epoch unix seconds, at_ms unix milliseconds, or quick presets at:"oldest"/"1y"/"latest"; omit all for latest available candle minus one candle; optional speed 0.25-2 where 1 = 1 candle per second and 2 = 2 candles per second; auto_play true to start playing immediately), "play", "pause", "step" (advance one candle), "set_speed" (speed 0.25-2), "exit" (return to live chart), "status". Replay feature must be enabled for the account. Returns compact replay state including cursor UTC, speed, bounds and at_end. If replay should run on another timeframe/instrument, call set_timeframe/set_instrument first; for ticks/range replay call set_candle_type first.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['start', 'play', 'pause', 'step', 'set_speed', 'exit', 'status'], 'description' => 'Replay action to perform.'],
                            'at' => ['type' => 'string', 'description' => 'For action "start": ISO UTC date/time (e.g. "2026-12-24T12:00:00Z"), or quick presets "oldest", "1y" (1 year ago) or "latest" matching the replay panel quick buttons. Interpreted as UTC when timezone is omitted. Omit to use latest available candle minus one candle.'],
                            'at_epoch' => ['type' => 'integer', 'description' => 'For action "start": alternative start time as unix timestamp in seconds.'],
                            'at_ms' => ['type' => 'integer', 'description' => 'For action "start": alternative start time as unix milliseconds (supports ms precision on ticks/range replay and normalizes to seconds on time replay).'],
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
                    'description' => 'Change chart view controls: mode "auto" (auto price scale + latest candle follow) or "free" (manual price scale), jump_to_latest true to scroll to the bottom-right jump-to-latest candle action, show_volume true/false for the header volume toggle, show_ohlc_legend true/false for the header OHLC legend toggle, fullscreen true/false for the header fullscreen toggle (falls back to expanded chart mode if native fullscreen is blocked). Only include fields you want to change.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'mode' => ['type' => 'string', 'enum' => ['auto', 'free'], 'description' => 'Chart scale/follow mode.'],
                            'jump_to_latest' => ['type' => 'boolean', 'description' => 'Scroll the chart to the latest candle (bottom-right jump button).'],
                            'show_volume' => ['type' => 'boolean', 'description' => 'Show or hide volume bars.'],
                            'show_ohlc_legend' => ['type' => 'boolean', 'description' => 'Show or hide the OHLC legend.'],
                            'fullscreen' => ['type' => 'boolean', 'description' => 'Enter or exit chart fullscreen/expanded view.'],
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
     * Provider-facing descriptions are intentionally compact: every request carries all
     * allowed tool schemas, so verbose docs here would be billed as input tokens on
     * every prompt (even a greeting). Schema fields, enums and limits stay identical.
     *
     * @var array<string, string>
     */
    private const PROVIDER_TOOL_DESCRIPTIONS = [
        'get_drawings' => 'Get chart drawings with id, tool, label, anchors (time, price), settings and timeframe. Call before updating/deleting when the id is not in the snapshot.',
        'create_drawings' => 'Plot 1+ markings as one undoable group using built-in tools: trend_line, horizontal_line, vertical_line, price_range, long_position, short_position, fib_retracement, rectangle, circle, brush, pin_point, fvg_zone, candle_marker, text. Use time_epoch anchors and prices from the snapshot. settings carry tool options; default extendRight:true for new horizontal_line, rectangle and fvg_zone unless user asks false. Keep labels short (~22 chars). Use scan_* tools for indicator markings.',
        'update_drawing' => 'Modify an existing drawing: patch.points replaces anchors, patch.settings merges styles/options, patch.label/timeframe update metadata. Identify by id from snapshot/get_drawings or target latest/latest_ai. Never force extendRight:true when existing or user asks false. Keep labels short.',
        'delete_drawings' => 'Remove drawings using explicit ids, or scope latest|ai|all when ids are omitted. Use scope all only when the user explicitly asks to clear ALL drawings.',
        'scan_fvgs' => 'Detect FVG/imbalance zones with the EXACT MQL-parity chart FVG algorithm (same as chart FVG overlay). direction, types (omit for standard+inversion), count (use exact requested count, max 50), unused_only:false default includes mitigated zones; true only when user asks unused/unmitigated/open. plot:true draws fvg_zone drawings. source_timeframe scans the exact 300-candle server window without changing chart timeframe. Requires FVG feature permission.',
        'scan_blocks' => 'Detect order blocks, breakers and rejection blocks with the EXACT MQL-parity chart Blocks algorithm. types omit for chart-default OB + Breaker; use REJECT_BULL/REJECT_BEAR only when rejection/wick blocks asked. direction, count (exact requested, max 50), unused_only:false default includes mitigated; true only when unmitigated/open asked. plot:true draws blocks. source_timeframe scans the exact 300-candle server window without changing chart timeframe. Requires Blocks feature permission.',
        'scan_swings' => 'Detect SMC swing levels with the EXACT chart Levels algorithm (MQL5 SMC parity). kind high|low|both, types exactly as user named, count per side (requested, default 3, max 50), include_broken:true default; false only for active/unbroken. plot:true draws horizontal lines. source_timeframe scans the exact 300-candle server window without changing chart timeframe. Requires Levels feature permission.',
        'scan_levels' => 'Find key support/resistance near current price from the EXACT chart Levels algorithm. count_per_side (requested, default 2, max 20), plot:true draws horizontal lines. source_timeframe scans the exact 300-candle server window without changing chart timeframe. Requires Levels feature permission.',
        'scan_candle_patterns' => 'Detect recent candlestick patterns: bullish_engulfing, bearish_engulfing, hammer, shooting_star, doji. pattern, count (requested, max 20), plot:true draws candle_marker drawings. source_timeframe scans the exact 300-candle server window without changing chart timeframe.',
        'get_chart_state' => 'Read current chart state: instrument, timeframe, candle type/limits/presets, canvas settings, custom timeframes, instrument filters, indicator settings/access, replay, view state and initial instruments. Use for state questions.',
        'set_timeframe' => 'Switch chart timeframe immediately. Accepts standard tokens (1m, 3m, 5m, 15m, 30m, 1h, 2h, 4h, 6h, 8h, 12h, 1D, 3D, 1W) or valid custom tokens like 7m, 90m, 2D.',
        'set_custom_timeframe' => 'Create, save, apply or remove a saved custom timeframe via amount+unit (m minute, h hour, d day, w week, M month, Y year) or token (7m, 90m, 2D, 2W, 3M, 1Y). Validates server limits. remove_saved:true removes the saved token without applying it.',
        'set_candle_type' => 'Switch chart candle type: time, ticks or range. ticks: size (ticks per candle, within candle_type_details limits); range: range_multiplier preset (0.5, 1, 2, 5, 10) or size price distance. Non-preset custom sizes auto-save; save/remove_saved control saved sizes. type time returns to time timeframe.',
        'set_instrument' => 'Switch chart to another accessible instrument by key (symbol:123/dataset:45) or code/name (XAUUSD, BTCUSDT, NIFTY, dataset name). Optional source provider chip and market type filter disambiguate duplicates. Not found or access denied returns an error.',
        'configure_indicator' => 'Configure live chart overlays: indicator levels|fvg|blocks|all. enabled = master ON/OFF; types = per-type {mark/line/visible, color, label}; global options greyUsed, showUsed, usedColor, usedLabel, opacity, fillOpacity, midline, unmitigatedOnly; reset:true restores defaults. For clean chart call indicator:"all", enabled:false (only turns overlays OFF, never deletes drawings). Confirm exact returned enabled flags.',
        'configure_canvas' => 'Control Canvas settings: show_timer, show_spread, show_ask, show_bid (live quote overlays), up_color/down_color (#rrggbb candle/wick/volume colors), preset classic|mint|ocean|violet, reset:true for defaults.',
        'control_replay' => 'Control bar-by-bar chart replay: action start|play|pause|step|set_speed|exit|status. start accepts at ISO UTC or quick presets oldest|1y|latest, at_epoch unix seconds or at_ms milliseconds; optional speed 0.25-2 and auto_play. exit returns to live chart. Requires Replay permission.',
        'focus_drawing' => 'Select, highlight and center a drawing on the chart by id or target latest|latest_ai.',
        'set_chart_view' => 'Change chart view: mode auto|free (price scale/latest follow), jump_to_latest, show_volume, show_ohlc_legend, fullscreen true/false.',
        'drawing_history' => 'Undo or redo the latest drawing edit: action undo|redo.',
    ];

    /**
     * Compact overrides for the longest parameter descriptions in tool schemas.
     *
     * @var array<string, array<string, string>>
     */
    private const PROVIDER_PARAMETER_DESCRIPTIONS = [
        'create_drawings' => [
            'function.parameters.properties.drawings.items.properties.label' => 'Optional short label (~22 chars).',
            'function.parameters.properties.drawings.items.properties.settings' => 'Tool style/options: color, width, fill, direction, pattern, text, label, extendRight, etc. Default extendRight:true for new horizontal_line, rectangle and fvg_zone when unspecified; honor explicit extendRight:false and custom settings.',
            'function.parameters.properties.drawings.items.properties.timeframe' => 'Optional timeframe token (e.g. 1m, 5m, 1h); omit for all timeframes.',
            'function.parameters.properties.timeframe' => 'Default timeframe for drawings; omit for all timeframes.',
        ],
        'update_drawing' => [
            'function.parameters.properties.patch.properties.points' => 'Complete replacement anchor list matching the tool point count (1, 2 or 3). Only for moving/resizing.',
            'function.parameters.properties.patch.properties.settings' => 'Settings to merge into existing style/options (color, width, fill, label, direction, pattern, text, extendRight, etc). Preserve custom settings; never force extendRight back to true when false.',
            'function.parameters.properties.patch.properties.label' => 'New short label (~22 chars recommended); empty string clears it.',
        ],
        'scan_fvgs' => [
            'function.parameters.properties.direction' => 'Filter direction: bullish, bearish or any (default).',
            'function.parameters.properties.types' => 'Optional exact types; omit for FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR. Include VOL_IMB only if user asks volume imbalance.',
            'function.parameters.properties.count' => 'Number of latest matches to return/plot (default 1; use exact user count, max 50).',
            'function.parameters.properties.unused_only' => 'false (default) includes mitigated/used zones like the chart; true = only unmitigated/unused zones.',
            'function.parameters.properties.plot' => 'true = draw selected zones on chart; false = scan only.',
            'function.parameters.properties.source_timeframe' => 'Optional source timeframe (e.g. 15m, 1h, 4h, 1D); scans the exact 300-candle server window without changing chart timeframe.',
        ],
        'scan_blocks' => [
            'function.parameters.properties.types' => 'Optional exact types; omit for OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR; REJECT_* only when rejection/wick blocks asked.',
            'function.parameters.properties.count' => 'Number of latest matches to return/plot (default 1; use exact user count, max 50).',
            'function.parameters.properties.unused_only' => 'false (default) includes mitigated/used zones like the chart; true = only unmitigated/unused zones.',
            'function.parameters.properties.source_timeframe' => 'Optional source timeframe (e.g. 15m, 1h, 4h, 1D); scans the exact 300-candle server window without changing chart timeframe.',
        ],
        'scan_swings' => [
            'function.parameters.properties.kind' => 'high = high-side levels, low = low-side levels, both = high + low sides.',
            'function.parameters.properties.types' => 'Exact chart Levels types requested, e.g. ["STH","STL"], ["ITH"], or all six STH,STL,ITH,ITL,LTH,LTL.',
            'function.parameters.properties.count' => 'Number of latest levels per side to return/plot (default 3; use exact user count, max 50).',
            'function.parameters.properties.source_timeframe' => 'Optional source timeframe (e.g. 15m, 1h, 4h, 1D); scans the exact 300-candle server window without changing chart timeframe.',
        ],
        'scan_levels' => [
            'function.parameters.properties.source_timeframe' => 'Optional source timeframe (e.g. 15m, 1h, 4h); scans the exact 300-candle server window without changing chart timeframe.',
        ],
        'scan_candle_patterns' => [
            'function.parameters.properties.source_timeframe' => 'Optional source timeframe (e.g. 15m, 1h, 4h); scans the exact 300-candle server window without changing chart timeframe.',
        ],
        'configure_indicator' => [
            'function.parameters.properties.types' => 'Per-type overrides keyed by type, e.g. {"STH":{"mark":false,"line":false,"color":"#f08080","label":"STH"}}.',
            'function.parameters.properties.settings' => 'Optional global options: greyUsed, showUsed, usedColor, usedLabel, opacity/fillOpacity, midline, unmitigatedOnly.',
        ],
        'control_replay' => [
            'function.parameters.properties.at' => 'For start: ISO UTC time (e.g. 2026-12-24T12:00:00Z) or quick preset oldest|1y|latest.',
            'function.parameters.properties.at_ms' => 'For start: unix milliseconds (ms precision on ticks/range; normalized to seconds on time charts).',
        ],
    ];

    /**
     * Stable full tool set for the account's feature permissions. Every allowed tool
     * is always present (no prompt-keyword filtering) so the bot never misses a
     * feature and the provider prompt prefix stays cache-friendly.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitionsForFeatures(?array $allowedFeatures = null): array
    {
        $featureRequirements = [
            'scan_fvgs' => 'fvg',
            'scan_blocks' => 'blocks',
            'scan_swings' => 'levels',
            'scan_levels' => 'levels',
            'control_replay' => 'replay',
        ];

        return array_values(array_map(
            static fn (array $definition): array => self::compactProviderDefinition($definition),
            array_filter(
                self::definitions(),
                function (array $definition) use ($allowedFeatures, $featureRequirements): bool {
                    $name = $definition['function']['name'] ?? '';
                    $requiredFeature = $featureRequirements[$name] ?? null;

                    if ($requiredFeature === null || ! is_array($allowedFeatures)) {
                        return true;
                    }

                    return in_array($requiredFeature, $allowedFeatures, true);
                },
            ),
        ));
    }

    /**
     * Swap verbose catalog docs for the concise provider-facing descriptions while
     * keeping every schema field, enum, default and constraint untouched.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private static function compactProviderDefinition(array $definition): array
    {
        $name = (string) ($definition['function']['name'] ?? '');

        if (isset(self::PROVIDER_TOOL_DESCRIPTIONS[$name])) {
            $definition['function']['description'] = self::PROVIDER_TOOL_DESCRIPTIONS[$name];
        }

        foreach (self::PROVIDER_PARAMETER_DESCRIPTIONS[$name] ?? [] as $path => $description) {
            $segments = explode('.', $path);
            $target = &$definition;

            foreach ($segments as $segment) {
                if (! isset($target[$segment]) || ! is_array($target[$segment])) {
                    unset($target);
                    continue 2;
                }

                $target = &$target[$segment];
            }

            $target['description'] = $description;
            unset($target);
        }

        return $definition;
    }

    public static function definitionsForPrompt(string $prompt, ?array $allowedFeatures = null): array
    {
        return self::definitionsForFeatures($allowedFeatures);
    }

    public static function drawingToolGuide(): string
    {
        return implode("\n", [
            '## Drawing tools — complete customization reference (ALL 14 built-in tools)',
            '- create_drawings plots 1+ markings as one undoable group; update_drawing patches an existing drawing by id or target latest/latest_ai. Supported tools and settings:',
            '- trend_line: 2 pts; {color, width, locked}.',
            '- horizontal_line / vertical_line: 1 pt; {color, width, text (<=120), textAlign left|center|right, locked}.',
            '- price_range: 2 pts; {color, width, fill, autoColor, showDiagonal, showLabel, labelPosition top|inside|bottom, label, showPercent, showPoints, showPriceDiff, showBars, showDuration, locked}.',
            '- long_position / short_position: 3 pts [entry, target, stop]; {qty, leverage, amount, slMode points|percent|amount, tpMode, showLabels, showAxisLabels, color, locked}.',
            '- fib_retracement: 2 pts; {color, width, fill, fibLevels (1-24 ratios -100..100), locked}.',
            '- rectangle: 2 pts; {color, width, fill, extendLeft, extendRight, showPriceLabels, locked}.',
            '- circle (ellipse): 2 pts; {color, width, fill, locked}.',
            '- brush (pencil): 2-400 pts; {color, width, locked}.',
            '- pin_point: 1 pt; {color, width, text (<=120), textAlign, showPrice, showDate, showTime, labelBg, labelPosition top|right|bottom|left, showHLine, showVLine, hLineColor, vLineColor, locked}.',
            '- fvg_zone: 2 pts opposite corners; {color, width, fill, direction bullish|bearish, label (<=80), extendRight, fillOpacity 4-60, midline, locked}.',
            '- candle_marker: 1 pt; {color, width, direction bullish|bearish|neutral, pattern, label (<=80), locked}.',
            '- text: 1 pt; {text required (1-200), fontSize 10-32, color, locked}.',
            '- Send only settings the user wants; colors #rrggbb, width 1-4. If the user says "same style/customization" or references an existing drawing, call get_drawings and copy that full settings object; update_drawing merges settings and never drops customization. Default settings.extendRight:true only for new horizontal_line, rectangle and fvg_zone when unspecified, but preserve an existing or user-requested extendRight:false.',
            '- The scanner tools automatically apply the account\'s saved Levels/FVG/Blocks customization (visible types, colors, labels, used styling, unmitigatedOnly, midline, fillOpacity). Do not manually restyle scanner output; use configure_indicator for customization then scan/plot.',
        ]);
    }

    public static function systemGuide(): string
    {
        return implode("\n", [
            '## Chart tools — you CAN plot, modify, scan, switch timeframe/instrument, configure indicators, control replay and change chart view',
            'You are connected to the chart through tools. Whenever the user asks to mark, plot, scan, remove, change, recolor, move or modify anything on the chart, or to change timeframe/instrument/custom timeframe, configure/clean Levels/FVG/Blocks/overlays, control replay or change chart view, you MUST call the tools instead of only describing it. After tool results come back, confirm briefly what you actually did using the returned tool names and values. NEVER say "Done" or claim an overlay/setting changed unless a tool result in this turn shows ok:true with that state; if no tool was called, explicitly say nothing was changed.',
            '- Prefer built-in tools first: fvg_zone, candle_marker, horizontal_line, trend_line, rectangle, long_position, short_position, fib_retracement, price_range, pin_point, text, circle, vertical_line, brush.',
            self::drawingToolGuide(),
            '- Scanners are the ONLY data source for markings: scan_fvgs (FVG/imbalance/IFVG), scan_blocks (order blocks/breakers/rejection blocks), scan_swings (STH/STL/ITH/ITL/LTH/LTL), scan_levels (support/resistance), scan_candle_patterns (engulfing, hammer, shooting star, doji). They run the EXACT same MQL-parity algorithms as the chart overlays (current loaded candles for the current timeframe; exact 300-candle server window for another source_timeframe). NEVER guess indicator levels/zones with create_drawings — use scanner plot:true to draw, plot:false only to scan. Summarize exact returned values; if found:0 report the exact found count honestly.',
            '- Feature permissions are mandatory: Levels for scan_swings/scan_levels, FVG for scan_fvgs, Blocks for scan_blocks, Replay for control_replay. If snapshot says blocked or a tool returns a permission error, refuse that part in ONE short sentence (e.g. "Levels aapke account me active nahi hai, isliye main ye mark nahi kar sakta."). Do NOT mention admin/Traders permissions/how to enable it; do NOT suggest turning it on; do NOT reveal blocked values; do NOT bypass with manual create_drawings. A tool permission error is final — do not retry with another marking tool.',
            '- Multi-timeframe: every scanner accepts optional source_timeframe (5m, 10m, 15m, 1h, 4h, 1D). It scans the exact 300-candle server window without changing chart timeframe or calling set_timeframe. Plotted scanner drawings appear on the current chart; labels include the source timeframe suffix.',
            '- Scan mappings: STH/STL/swing/Levels → scan_swings with types exactly named (e.g. STH/STL → kind:"both", types:["STH","STL"]; ITH → types:["ITH"]; generic Levels → all six STH, STL, ITH, ITL, LTH, LTL), count per side requested (default 3, max 50), include_broken:true default, plot:true when marking. scan_levels only for key support/resistance. scan_candle_patterns with matching pattern. scan_blocks with types omitted for default OB + Breaker, REJECT_BULL/REJECT_BEAR only when asked, direction, count, unused_only:true only when unmitigated/open asked. scan_fvgs with direction, types omitted for default standard + inversion FVG, include VOL_IMB only if asked, count exact requested (e.g. "10 FVG" → count:10), unused_only:false default; true only unused/unmitigated/open. Reply ONLY exact marked labels + prices/zones (one compact line each); skip time/CE/mitigation/status unless asked.',
            '- Clean-chart multi-timeframe example: "1H candle ka STH/STL mark karo aur 15m ki FVG mark karo 1m chart pe" → keep chart 1m (no set_timeframe), ensure overlays OFF (if any ON call configure_indicator indicator:"all", enabled:false; if already OFF skip), then scan_swings({kind:"both", types:["STH","STL"], count:3, source_timeframe:"1h", plot:true}) and scan_fvgs({direction:"any", count:1, source_timeframe:"15m", plot:true}). Keep chart clean and summarize source timeframe + exact returned values.',
            '- Anchor times MUST be exact unix seconds copied from snapshot time_epoch; prices realistic from snapshot or requested level. fvg_zone: 2 anchors at opposite gap corners (bearish: candle1.low & candle3.high; bullish: candle1.high & candle3.low; never middle candle or full displacement); settings.direction bullish|bearish, short label. candle_marker: 1 anchor at candle time + high/low/close; direction, pattern, label. horizontal_line: 1 anchor at latest candle time + level; text in settings.text. long_position/short_position: 3 anchors [entry, target, stop] with entry at latest candle time and target/stop ~10-20 candles ahead. Other 2-anchor tools: trend_line, rectangle, circle, fib_retracement, price_range; 1-anchor: pin_point, text, vertical_line, candle_marker, horizontal_line; text needs settings.text.',
            '- AI labels/text short and compact (~22 chars); preserve exact user-provided wording. Default settings.extendRight:true for new horizontal_line, rectangle and fvg_zone when unspecified; honor explicit extendRight:false/custom style and never force extendRight back to true on update_drawing.',
            '- Remove/modify drawings: use id from snapshot or get_drawings; relative requests → delete_drawings scope "latest" or update_drawing target "latest"; never duplicate. scope "all" only when explicitly clearing ALL drawings; scope "ai" only AI/bot drawings. update_drawing.patch.points is the full replacement list; patch.settings merges. If a tool returns ok:false, fix arguments and retry once or briefly explain.',
            '- Workspace tools — use whenever the user asks to change the chart, never just describe:',
            '- get_chart_state: read instrument, timeframe, candle type (time/ticks/range) with candle_type_details (limits, presets, saved custom ticks/range sizes), canvas settings (timer/spread/ask/bid, colors, presets), available/saved custom timeframes, instrument_filters, indicator settings/access, replay, view state (auto/free, scrolled_back/jump, volume, OHLC legend, fullscreen), initial instruments. Use for "kya levels on hai", "current timeframe/type kya hai", "kitne ticks chart pe hu", "canvas colors kya hai".',
            '- set_timeframe: switch time timeframe immediately; standard tokens (1m, 3m, 5m, 15m, 30m, 1h, 2h, 4h, 6h, 8h, 12h, 1D, 3D, 1W) or valid custom tokens (7m, 90m, 2D).',
            '- set_custom_timeframe: create/save/apply from amount+unit (m, h, d, w, M, Y) or token (7m, 90m, 2D, 2W, 3M, 1Y); validates server limits. remove_saved:true removes a saved token without applying.',
            '- set_candle_type: switch time|ticks|range. ticks: size within candle_type_details limits; range: range_multiplier preset (0.5, 1, 2, 5, 10) or size price distance. Non-preset custom sizes auto-save; save/remove_saved manage saved sizes; type "time" returns to time timeframe.',
            '- set_instrument: switch accessible instrument by key ("symbol:123") or code/name; optional source and market type filters; not found/access denied — error, report honestly.',
            '- configure_indicator: control overlays levels|fvg|blocks|all. enabled = master ON/OFF; types per-type styles {mark/line/visible, color, label}; global greyUsed, showUsed, usedColor, usedLabel, opacity/fillOpacity, midline, unmitigatedOnly; reset:true restores defaults. Clean/saaf overlays off: indicator:"all", enabled:false (never deletes drawings; use delete_drawings only when explicitly asked to remove drawings/markings). For "levels on karo"/"FVG off karo"/custom colors use configure_indicator. Confirm exact returned enabled flags.',
            '- configure_canvas: show_timer, show_spread, show_ask, show_bid, up_color/down_color (#rrggbb), preset classic|mint|ocean|violet, reset:true.',
            '- control_replay: action start|play|pause|step|set_speed|exit|status. start accepts at ISO UTC or presets oldest|1y|latest, at_epoch, at_ms; optional speed 0.25-2, auto_play; exit returns live. Set timeframe/instrument/candle type first if needed.',
            '- set_chart_view: mode auto|free, jump_to_latest, show_volume, show_ohlc_legend, fullscreen.',
            '- focus_drawing: id or target latest|latest_ai. drawing_history: action undo|redo.',
            '- After chart actions succeed, reply very short: 1 done line + compact list of ONLY marked/changed label + price/zone. No extra analysis, CE/mitigation/status/broken notes, drawing ids/timestamps or suggestion menu unless asked. Never claim success unless tool result ok:true; if no tool was called this turn, say clearly nothing was changed.',
        ]);
    }
}
