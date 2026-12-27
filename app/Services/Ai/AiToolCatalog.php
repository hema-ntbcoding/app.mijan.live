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
                    'description' => 'Read the current chart workspace state: instrument, timeframe, candle type (time/ticks/range) with limits/presets/saved custom ticks and range sizes, canvas settings (timer/spread/ask/bid, candle colors, presets), available and saved custom timeframes, Levels/FVG/Blocks indicator settings and feature access, replay state, view state (auto/free, jump/scrolled_back, volume, OHLC legend, range measure mode, fullscreen), accessible instrument filters (market types/sources), drawing count and initial accessible instruments. Use before answering questions about current chart settings or when unsure of a tool argument.',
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
                    'description' => 'Change chart view controls: mode "auto" (auto price scale + latest candle follow) or "free" (manual price scale), jump_to_latest true to scroll to the bottom-right jump-to-latest candle action, show_volume true/false for the header volume toggle, show_ohlc_legend true/false for the header OHLC legend toggle, measure_mode true/false for the header Range measure mode toggle, fullscreen true/false for the header fullscreen toggle (falls back to expanded chart mode if native fullscreen is blocked). Only include fields you want to change.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'mode' => ['type' => 'string', 'enum' => ['auto', 'free'], 'description' => 'Chart scale/follow mode.'],
                            'jump_to_latest' => ['type' => 'boolean', 'description' => 'Scroll the chart to the latest candle (bottom-right jump button).'],
                            'show_volume' => ['type' => 'boolean', 'description' => 'Show or hide volume bars.'],
                            'show_ohlc_legend' => ['type' => 'boolean', 'description' => 'Show or hide the OHLC legend.'],
                            'measure_mode' => ['type' => 'boolean', 'description' => 'Enable or disable Range measure mode (drag on chart to measure).'],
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

        return array_values(array_filter(
            self::definitions(),
            function (array $definition) use ($allowedFeatures, $featureRequirements): bool {
                $name = $definition['function']['name'] ?? '';
                $requiredFeature = $featureRequirements[$name] ?? null;

                if ($requiredFeature === null || ! is_array($allowedFeatures)) {
                    return true;
                }

                return in_array($requiredFeature, $allowedFeatures, true);
            },
        ));
    }

    public static function definitionsForPrompt(string $prompt, ?array $allowedFeatures = null): array
    {
        return self::definitionsForFeatures($allowedFeatures);
    }

    public static function drawingToolGuide(): string
    {
        return implode("\n", [
            '## Drawing tools — complete customization reference (ALL 14 built-in tools)',
            '- Every tool below is available in create_drawings and update_drawing. Pass only the settings the user wants; defaults are used otherwise. Top-level label (<=120 chars) is drawing-list metadata. settings.text is drawn text on horizontal_line, vertical_line, pin_point and text. settings.label is drawn on price_range, fvg_zone and candle_marker. Colors use #rrggbb; width is 1-4; all boolean flags accept true/false.',
            '- trend_line: 2 points; settings {color, width, locked}.',
            '- horizontal_line: 1 point; settings {color, width, text (<=120), textAlign left|center|right, locked}.',
            '- vertical_line: 1 point; settings {color, width, text (<=120), textAlign left|center|right, locked}.',
            '- price_range: 2 points; settings {color, width, fill, autoColor, showDiagonal, showLabel, labelPosition top|inside|bottom, label (<=80), showPercent, showPoints, showPriceDiff, showBars, showDuration, locked}.',
            '- long_position / short_position: 3 points [entry, target, stop]; settings {qty (>0), leverage (1-1000), amount (>0 legacy), slMode points|percent|amount, tpMode points|percent|amount, showLabels, showAxisLabels, color, locked}.',
            '- fib_retracement: 2 points; settings {color, width, fill, fibLevels: array of 1-24 ratios between -100 and 100 (default [0,0.236,0.382,0.5,0.618,0.786,1]), locked}.',
            '- rectangle: 2 points; settings {color, width, fill, extendLeft, extendRight, showPriceLabels, locked}.',
            '- circle (ellipse): 2 points; settings {color, width, fill, locked}.',
            '- brush (pencil): 2-400 points freehand; settings {color, width, locked}.',
            '- pin_point: 1 point; settings {color, width, text (<=120), textAlign left|center|right, showPrice, showDate, showTime, labelBg, labelPosition top|right|bottom|left, showHLine, showVLine, hLineColor, vLineColor, locked}.',
            '- fvg_zone: 2 points opposite corners; settings {color, width, fill, direction bullish|bearish, label (<=80), extendRight, fillOpacity (4-60), midline, locked}.',
            '- candle_marker: 1 point; settings {color, width, direction bullish|bearish|neutral, pattern (<=60), label (<=80), locked}.',
            '- text: 1 point; settings {text required 1-200 chars, fontSize 10-32, color, locked}.',
            '- Respect customization: if the user says "same style/customization", "according to my settings", or references an existing drawing, call get_drawings and copy that drawing\'s full settings onto the new/updated drawing. update_drawing merges settings, so send only changed keys and never drop other customization. Do not override explicit user settings; default settings.extendRight:true only for new horizontal_line, rectangle and fvg_zone when extendRight is not specified, and preserve an existing or user-requested extendRight:false.',
            '- The scanner tools automatically apply the account\'s saved Levels/FVG/Blocks customization (enabled/visible types, mark vs line flags, custom colors/labels, used/greyUsed/showUsed/usedColor/usedLabel, unmitigatedOnly, midline, fillOpacity). Do not manually restyle scanner output; for customization changes use configure_indicator and then scan/plot.',
        ]);
    }

    public static function systemGuide(): string
    {
        return implode("\n", [
            '## Chart tools — you CAN plot, modify, scan, switch timeframe/instrument, configure indicators, control replay and change chart view',
            'You are connected to the chart through tools. Whenever the user asks to mark, plot, scan, remove, change, recolor, move or modify anything on the chart, or to change timeframe/instrument/custom timeframe, configure/clean Levels/FVG/Blocks/overlays, control replay or change chart view, you MUST call the tools instead of only describing it. After tool results come back, confirm briefly what you actually did using the returned tool names and values. NEVER say "Done" or claim an overlay/setting changed unless a tool result in this turn shows ok:true with that state; if no tool was called, explicitly say nothing was changed.',
            '- Prefer built-in tools first: fvg_zone, candle_marker, horizontal_line, trend_line, rectangle, long_position, short_position, fib_retracement, price_range, pin_point, text, circle, vertical_line, brush.',
            self::drawingToolGuide(),
            '- Deterministic scanners are the ONLY data source for markings — ALWAYS call them instead of scanning candles mentally or inventing coordinates: scan_fvgs for FVG/imbalance/IFVG, scan_blocks for order blocks/breakers/rejection blocks, scan_swings for STH/STL/ITH/ITL/LTH/LTL/swing levels, scan_levels for key support & resistance, scan_candle_patterns for bullish/bearish engulfing, hammer, shooting star and doji. They run the EXACT same MQL-parity algorithms as the chart overlays (Levels, FVG, Blocks) on the exact chart candle window (current loaded chart candles for the current timeframe; exact 300-candle server window for another source_timeframe), so their prices, types, times and zones match the chart tools. NEVER use create_drawings manually to guess indicator levels/zones — use the scanner with plot:true. Set plot:true when the user asks to mark/plot on the chart; plot:false only for scan-only questions. These tools return exact values and created drawings; summarize the exact returned values and do NOT redraw duplicates. If a scanner returns found:0 or fewer than requested, report the exact found count and filters honestly instead of inventing levels.',
            '- Feature permissions are mandatory: Levels permission is required for scan_swings and scan_levels; FVG permission is required for scan_fvgs; Blocks permission is required for scan_blocks; Replay permission is required for control_replay. If the snapshot marks a feature blocked or says it is unavailable, or a tool returns a permission error, refuse that part in ONE short sentence (e.g. "Levels aapke account me active nahi hai, isliye main ye mark nahi kar sakta."). Do NOT mention admin, Traders permissions or how to enable it; do NOT suggest turning it on; do NOT list alternative features; do NOT reveal or derive blocked values; do NOT call the related scanner/workspace tool or bypass it with manual create_drawings. A tool permission error is final — do not retry with another marking tool and plot nothing for that restricted feature.',
            '- Multi-timeframe scanning: every scanner accepts optional `source_timeframe` (e.g. "5m", "10m", "15m", "1h", "4h", "1D"). For another timeframe it fetches the exact 300-candle window from the server and runs the exact chart algorithm (same as switching the chart to that timeframe) while the chart stays on its current timeframe and timeframe-change tools are NOT called. For the current timeframe it runs on the same loaded chart candles as the chart overlays, so results match the visible chart exactly. NEVER use set_timeframe to fulfill a multi-timeframe marking request unless the user explicitly asks to change the chart timeframe. Plotted scanner drawings are visible on the current chart (do not restrict them to the source timeframe); labels include the source timeframe suffix for cross-timeframe markings.',
            '- Example complex request: "1H candle ka STH/STL mark karo aur 15m ki FVG mark karo 1m chart pe" → keep the chart on 1m (do NOT call set_timeframe), keep overlays OFF (if Levels/FVG/Blocks are ON, call configure_indicator indicator:"all", enabled:false first; if already OFF do not touch them), then call scan_swings({kind:"both", types:["STH","STL"], count:3, source_timeframe:"1h", plot:true}) and scan_fvgs({direction:"any", count:1, source_timeframe:"15m", plot:true}). The chart remains clean (no overlay clutter) and only exact drawing markings appear. Summarize the source timeframe and the exact returned type/price/zone values.',
            '- Anchor times MUST be exact unix timestamps in seconds copied verbatim from the first column (`time_epoch`) of the snapshot candles table (or `time_epoch` in the latest/visible lines). Never calculate epoch from dates yourself and never invent timestamps. Anchor prices MUST be realistic numbers from the snapshot or very near the requested level — never invent random prices.',
            '- fvg_zone: 2 anchors = opposite corners of the exact imbalance gap between candle 1 and candle 3. Bearish FVG (candle1.low > candle3.high): [{time: candle1.time, price: candle1.low}, {time: candle3.time, price: candle3.high}]. Bullish FVG (candle1.high < candle3.low): [{time: candle1.time, price: candle1.high}, {time: candle3.time, price: candle3.low}]. Never use candle highs/lows of the middle candle or the full displacement range for the gap edges. settings.direction must be "bearish" or "bullish"; settings.label short text such as "Bearish FVG 3644.3-3643.6".',
            '- candle_marker: 1 anchor {time: candleTime, price: candleHigh/low/close}. settings.direction "bullish", "bearish" or "neutral"; settings.pattern e.g. "bullish_engulfing" or "hammer"; settings.label short text.',
            '- horizontal_line: 1 anchor {time: latestCandleTime, price: level}. Put the label in settings.text (e.g. "STH 3650.5" or "Support 3620") plus settings.color and settings.width if useful.',
            '- long_position / short_position: 3 anchors in order [entry, target, stop]. Use the latest candle time for entry and a future timestamp roughly 10-20 candles ahead of the latest candle for target and stop.',
            '- trend_line, rectangle, circle, fib_retracement, price_range: 2 anchors. pin_point, text, vertical_line, candle_marker, horizontal_line: 1 anchor. text requires settings.text. long_position/short_position: 3 anchors.',
            '- STH/STL/swing/Levels requests: call scan_swings with the user timeframe as source_timeframe (do NOT switch chart timeframe), types equal to exactly what the user named (e.g. STH/STL → kind:"both", types:["STH","STL"]; ITH → types:["ITH"]; all chart Levels / generic "Levels mark karo" / "<TF> ke levels mark karo" → types:["STH","STL","ITH","ITL","LTH","LTL"], kind:"both"), count = requested number per side (up to 50; default 3), include_broken:true unless the user asks only active/unbroken levels, and plot:true when marking. Reply with ONLY the exact returned type + price per level (one compact line each; skip time/broken/status unless asked) — never rename a returned ITH/LTH as STH or change a price. Use scan_levels ONLY for key support/resistance / S-R requests (call with count_per_side and plot:true; also supports source_timeframe; derived from exact chart Levels data near current price). Candle pattern requests (bullish engulfing etc.): call scan_candle_patterns with the matching pattern, count and plot:true (also supports source_timeframe). Blocks/order block/breaker/rejection requests: call scan_blocks with types (omit for chart-default OB + Breaker; use REJECT_BULL/REJECT_BEAR only when rejection/wick blocks asked), direction, count, unused_only:true only when unmitigated/open blocks asked, source_timeframe and plot:true. Reply with ONLY the marked labels + prices/zones compactly (one per line, no extra commentary). Scanner output automatically follows the saved Levels customization (mark/line flags, colors, labels, used styling); if the user says "according to my customization/levels settings", call scan_swings with plot:true and let the scanner apply it — change customization only through configure_indicator.',
            '- FVG/imbalance requests: call scan_fvgs with the user timeframe as source_timeframe (do NOT switch chart timeframe), direction, types (omit for chart-default standard + inversion FVG; include VOL_IMB only if the user asks for volume imbalance), count = the exact number the user asked for (up to 50; e.g. "10 FVG" → count:10), and plot:true when marking. unused_only:false (default) matches the chart FVG overlay by including mitigated/used zones too (used standard FVGs render grey); set unused_only:true only when the user asks for unused/unmitigated/open FVG. For "latest unused FVG mark karo" use scan_fvgs({direction:"any", count:1, unused_only:true, plot:true}). The returned zones are exact chart FVG values — in the reply list ONLY each marked label + zone (one compact line each; no CE/mitigation/time/status unless asked). If found:0 or fewer than requested, state only the exact found count in one short line. Only use create_drawings manually for an FVG when the user supplies custom coordinates independent of the scan. scan_fvgs automatically applies the saved FVG customization (visible types, colors, labels, grey/showUsed/unmitigatedOnly/used styling, fillOpacity, midline) — omit manual color/label overrides when the user asks according to customization.',
            '- Clean-chart multi-timeframe marking: when the user asks to mark levels/zones using drawings while keeping the chart clean, ensure Levels/FVG/Blocks overlays are OFF (call configure_indicator indicator:"all", enabled:false if any overlay is currently ON; if all are already OFF, skip the call). Never enable overlays as part of a multi-timeframe marking request. Keep chart timeframe unchanged; plot only drawings via scan_* plot:true.',
            '- To remove or modify a drawing: if its id is already in the snapshot drawings, use it directly; otherwise call get_drawings first. For relative requests ("last wali hatao", "usko red karo", "label change karo", "neeche shift karo"), use the id or delete_drawings scope "latest" / update_drawing target "latest"; never create a duplicate. Use delete_drawings scope "all" only when the user explicitly asks to clear/remove ALL drawings, and scope "ai" only when they ask to remove all AI/bot drawings.',
            '- update_drawing.patch.points must be the complete replacement anchor list for that tool. patch.settings is merged with existing settings.',
            '- AI-generated marking labels/text should stay short and compact (~22 characters): e.g. "STH 3662.637", "STL 3582.574 1h", "15m 3635.745-3633.524", "R 3639.907", "Bull Engulf". NEVER add long sentences, dates/times or repeated words unless the user explicitly gives exact custom text/label — preserve exact user-provided wording (within tool limits). Scanners already generate compact labels.',
            '- Right-edge extension: default settings.extendRight:true for new horizontal_line, rectangle and fvg_zone markings when extendRight is not specified (scanner tools already do this automatically). If the user explicitly asks extendRight:false or wants to copy an existing/custom style, honor it; never force extendRight back to true on update_drawing.',
            '- If a tool result has ok:false or an error, read the error, fix the arguments and retry once when possible; otherwise explain briefly in Hinglish what failed.',
            '- Workspace tools — use them whenever the user asks to change the chart, never just describe:',
            '- get_chart_state: read current instrument, timeframe, candle type (time/ticks/range) with candle_type_details (limits, presets, saved custom ticks/range sizes), canvas settings (timer/spread/ask/bid, colors, presets), available/saved custom timeframes, instrument_filters (market types/sources), Levels/FVG/Blocks indicator settings and feature access, replay state, view state (auto/free, scrolled_back/jump, volume, OHLC legend, measure_mode, fullscreen) and initial accessible instruments. Use it for state questions like "kya levels on hai", "current timeframe/type kya hai", "kitne ticks chart pe hu", "canvas colors kya hai", "available timeframes batao".',
            '- set_timeframe: switch chart time timeframe immediately. Use standard tokens (1m, 3m, 5m, 15m, 30m, 1h, 2h, 4h, 6h, 8h, 12h, 1D, 3D, 1W) or valid custom tokens like 7m, 90m, 2D. Use for "5m chart karo", "15m pe switch karo", "timeframe change karo".',
            '- set_custom_timeframe: create/save/apply a custom timeframe from amount + unit (m minute, h hour, d day, w week, M month, Y year) or token (7m, 90m, 2D, 2W, 3M, 1Y). It validates server limits, saves it to saved custom timeframes and applies immediately. Use remove_saved:true with token to remove a saved custom timeframe without changing the chart. Use for "custom timeframe 7m banao/set karo", "saved 7m custom timeframe hatao".',
            '- set_candle_type: switch chart candle type time|ticks|range with full customization. ticks: pass size (ticks per candle, integer within candle_type_details.ticks min-max); range: pass range_multiplier (preset multiplier like 0.5, 1, 2, 5, 10) or size (price distance within candle_type_details.range min-max). Non-preset custom sizes auto-save to the "Your custom" lists unless save:false; save:true forces save; remove_saved:true with type+size removes a saved custom tick/range size for the current instrument. type "time" returns to the time timeframe. Use for "100 ticks chart banao", "75 ticks custom banao", "range 1.5 wala chart", "range chart 2x karo", "ticks chart se time pe wapas aao", "saved 75 ticks hatao".',
            '- set_instrument: switch chart to another accessible instrument by key ("symbol:123") or code/name search (XAUUSD, BTCUSDT, NIFTY, dataset name). Optional source (provider chip key like binance, custom) and type (forex, metal, crypto, index, synthetic, equity, futures, commodity, currency) filters mirror the instrument picker provider/type chips and disambiguate duplicate codes. It searches all accessible instruments; not found or market access denied returns an error — report honestly.',
            '- configure_indicator: control live chart overlays for indicator "levels", "fvg", "blocks" or "all". Global enabled true/false = master ON/OFF. Per-type styles via types: levels types STH, STL, ITH, ITL, LTH, LTL each {mark:boolean, line:boolean, color:"#rrggbb", label:"text"}; fvg types FVG_BULL, FVG_BEAR, IFVG_BULL, IFVG_BEAR, VOL_IMB each {visible:boolean, color, label}; blocks types OB_BULL, OB_BEAR, BREAKER_BULL, BREAKER_BEAR, REJECT_BULL, REJECT_BEAR each {visible, color, label}. Global options: levels greyUsed, showUsed, usedColor, usedLabel, opacity (20-100); fvg/blocks midline, unmitigatedOnly, greyUsed, showUsed, usedColor, usedLabel, fillOpacity (4-60). For "levels on karo", "FVG band karo", "blocks dikhao", color/label/filter changes use configure_indicator. For "Clean kro", "chart saaf karo", "sab overlays band karo", "overlays off karo", "sirf candles/price action dikhao" call configure_indicator with indicator:"all" and enabled:false (or enabled:true for "sab overlays on karo"); this only turns Levels/FVG/Blocks overlays off/on and never deletes drawings — use delete_drawings only when the user explicitly asks to remove drawings/markings. Use scan_* tools for finding/plotting drawings; configure_indicator only controls live overlays. If blocked for account the tool returns error — tell the user honestly. After a configure_indicator result, confirm the exact enabled flags returned by the tool; never say an overlay is OFF unless the result shows enabled:false. Use reset:true (with optional enabled true/false) to restore defaults like the panel Reset button; indicator "all" + reset:true resets all three.',
            '- configure_canvas: control Canvas settings — show_timer, show_spread, show_ask, show_bid (live quote overlays), up_color/down_color (hex #rrggbb candle/wick/volume colors), preset classic|mint|ocean|violet, or reset:true for defaults. Use for "candle timer band karo", "spread dikhao", "ask/bid line chhupao", "green/red candle color badlo", "mint candles karo", "canvas settings reset karo".',
            '- control_replay: action start|play|pause|step|set_speed|exit|status. "start" accepts at (ISO UTC like 2026-12-24T12:00:00Z) or quick presets "oldest"/"1y"/"latest", at_epoch unix seconds, or at_ms unix milliseconds; omit all for latest available candle minus one candle; optional speed 0.25-2 (1 = 1 candle/sec, 2 = 2 candles/sec) and auto_play true to play immediately. step advances one candle; set_speed changes speed; exit returns to live chart. Replay uses current instrument+candle type/timeframe; for another timeframe/instrument call set_timeframe/set_instrument first, and for ticks/range replay call set_candle_type first. Feature blocked returns error.',
            '- set_chart_view: mode "auto" or "free" (price scale/latest follow), jump_to_latest true for the bottom-right jump icon, show_volume true/false for the header volume toggle, show_ohlc_legend true/false for the header OHLC legend toggle, measure_mode true/false for the header Range measure mode button, fullscreen true/false for the header fullscreen button. Use for auto/free mode, "latest candle pe le jao", "volume off karo", "OHLC legend chhupao", "range measure mode on karo", "fullscreen karo".',
            '- focus_drawing: id or target "latest"/"latest_ai" to select, highlight and center a drawing on the chart.',
            '- drawing_history: action "undo" or "redo" for the latest drawing edit.',
            '- After chart actions succeed, keep the reply very short: 1 done line + compact list of ONLY the marked/changed item label and price/zone (one per line). No extra analysis, no CE/mitigation/status/broken notes, no drawing ids/timestamps and no suggestion menu unless the user asks. Never claim an action succeeded unless the tool result says ok:true; if no tool was called this turn, say clearly in one short line that nothing was changed.',
        ]);
    }
}
