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
                    'description' => 'Plot one or more markings on the user chart as a single undoable group. Use built-in tools first. Common tools: fvg_zone (2 anchors = opposite corners of the exact imbalance gap: bearish [{time:candle1.time, price:candle1.low}, {time:candle3.time, price:candle3.high}], bullish [{time:candle1.time, price:candle1.high}, {time:candle3.time, price:candle3.low}]; settings.direction bullish|bearish, settings.label), candle_marker (1 anchor at candle time + price; settings.direction bullish|bearish|neutral, settings.pattern, settings.label), horizontal_line (1 anchor; settings.text optional label), trend_line (2 anchors), rectangle (2 anchors; settings.fill, extendLeft, extendRight), long_position and short_position (3 anchors: entry, target, stop), fib_retracement (2 anchors), pin_point or text (1 anchor), circle (2 anchors), vertical_line (1 anchor), brush (2+ anchors). Anchor times MUST be unix timestamps in seconds from the snapshot candles (time_epoch). Anchor prices MUST be realistic numeric prices from the snapshot near the requested levels. Optional style settings: color "#rrggbb", width 1-4, fill true|false.',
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
                                        'label' => ['type' => 'string', 'description' => 'Optional short label (max 80 characters).'],
                                        'settings' => [
                                            'type' => 'object',
                                            'description' => 'Tool style/options object. Examples: color "#10b981", width 2, fill true, direction "bullish", pattern "bullish_engulfing", label "Bullish FVG", text "Resistance 3650", extendRight true, showPriceLabels true.',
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
                    'description' => 'Modify an existing drawing: move or resize anchors (patch.points), change colors/styles/options (patch.settings, merged with existing settings), rename its label (patch.label) or timeframe. Identify it with id from get_drawings or the snapshot, or omit id and use target "latest" (newest drawing) or "latest_ai" (newest AI-created drawing).',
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
                                    'settings' => ['type' => 'object', 'description' => 'Settings to merge into the existing style/options (color hex, width, fill, label, direction, pattern, text, etc).', 'additionalProperties' => true],
                                    'label' => ['type' => 'string', 'description' => 'New label text (max 80 characters). Empty string clears it.'],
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
                    'description' => 'Deterministically scan the loaded candle snapshot for strict three-candle Fair Value Gaps and optionally plot them. Bullish FVG: candle1.high < candle3.low (gap bottom = candle1.high, top = candle3.low). Bearish FVG: candle1.low > candle3.high (gap top = candle1.low, bottom = candle3.high). ALWAYS use this tool for FVG or imbalance scan/marking requests — never scan FVG candles mentally. By default it returns only unused gaps: not already covered by an existing fvg_zone drawing and not yet traded back into by any later candle. When plot=true it directly draws the selected zones with exact coordinates and returns the created drawing ids — do not call create_drawings again for the same zones.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'direction' => ['type' => 'string', 'enum' => ['any', 'bullish', 'bearish'], 'description' => 'Filter by FVG direction. Default "any".'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5, 'description' => 'How many of the latest qualifying FVGs to return/plot. Default 1.'],
                            'unused_only' => ['type' => 'boolean', 'description' => 'true (default) = skip gaps already marked or already traded back into; false = include mitigated/marked gaps too.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw the selected zones on the chart with fvg_zone and return created drawings; false = scan only.'],
                            'timeframe' => ['type' => 'string', 'description' => 'Optional timeframe token for plotted drawings; omit for all timeframes.'],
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
                    'description' => 'Deterministically detect confirmed swing highs (STH) and/or swing lows (STL) in the loaded candles using fractal pivots: pivot_strength candles on each side must have lower highs (for a swing high) or higher lows (for a swing low). ALWAYS use this tool for STH/STL/swing-high/swing-low requests instead of guessing from raw candles. When plot=true it directly draws horizontal lines at the detected levels with STH/STL labels and returns the created drawings — do not redraw them manually.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'kind' => ['type' => 'string', 'enum' => ['high', 'low', 'both'], 'description' => 'high = STH swing highs; low = STL swing lows; both = both kinds.'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'How many latest swings per kind to return/plot. Default 3.'],
                            'pivot_strength' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'Candles required on each side to confirm a pivot. Default 2.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw horizontal lines at the detected levels and return created drawings; false = scan only.'],
                            'timeframe' => ['type' => 'string', 'description' => 'Optional timeframe token for plotted drawings; omit for all timeframes.'],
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
                    'description' => 'Deterministically find key support and resistance levels near the current price from confirmed swing pivots in the snapshot: resistance = recent swing highs above current price, support = recent swing lows below current price. ALWAYS use this for key support/resistance marking requests. When plot=true it directly draws horizontal lines with Support/Resistance labels and returns the created drawings.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'count_per_side' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5, 'description' => 'How many support and resistance levels to return/plot. Default 2 each.'],
                            'pivot_strength' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'Candles required on each side to confirm a pivot. Default 2.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw horizontal lines at the levels and return created drawings; false = scan only.'],
                            'timeframe' => ['type' => 'string', 'description' => 'Optional timeframe token for plotted drawings; omit for all timeframes.'],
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
                    'description' => 'Deterministically detect recent candlestick patterns in the loaded candles and optionally mark them with candle_marker. Supported patterns: bullish_engulfing, bearish_engulfing, hammer, shooting_star, doji. ALWAYS use this for candle pattern marking requests. When plot=true it draws a marker at each matched candle low/high with the pattern label and returns the created drawings.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'pattern' => ['type' => 'string', 'enum' => ['bullish_engulfing', 'bearish_engulfing', 'hammer', 'shooting_star', 'doji'], 'description' => 'Pattern to detect.'],
                            'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5, 'description' => 'How many latest matches to return/plot. Default 1.'],
                            'plot' => ['type' => 'boolean', 'description' => 'true = draw candle_marker drawings and return created drawings; false = scan only.'],
                            'timeframe' => ['type' => 'string', 'description' => 'Optional timeframe token for plotted drawings; omit for all timeframes.'],
                        ],
                        'required' => ['pattern', 'plot'],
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
    public static function definitionsForPrompt(string $prompt): array
    {
        $text = mb_strtolower(trim($prompt));

        if ($text === '') {
            return [];
        }

        $wanted = [];

        $wantsDelete = preg_match('/(?:\bdelete\b|\bremove\b|\bclear\b|\bhat(?:a|ao|ado|o|na)?\b|\bmita(?:o|do|na)?\b|\berase\b|\bsaaf\b)/u', $text) === 1;
        $wantsUpdate = preg_match('/(?:\bupdate\b|\bmodify\b|\bedit\b|\bchange\b|\brecolou?r\b|\bmove\b|\bresize\b|\brename\b|\bbad(?:a)?l(?:o|na|do)?\b|\bcolou?r\b)/u', $text) === 1;
        $wantsCreate = preg_match('/(?:\bdraw\b|\bplot\b|\bmark\b|\bcreate\b|\badd\b|\bbana(?:o|do|na)?\b|\blaga(?:o|do|na)?\b|\blagado\b|\bpoint\b|\bannotate\b|\bhighlight\b)/u', $text) === 1;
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
            'scan_swings' => '/(?:\bsth\b|\bstl\b|\bswings?\b|\bhigher high\b|\blower low\b|\bpivot\b|\bfractal\b)/u',
            'scan_levels' => '/(?:\bsupport\b|\bresistance\b|\bs\/r\b|\bkey levels?\b|\blevels?\b)/u',
            'scan_candle_patterns' => '/(?:\bengulf\w*\b|\bhammer\b|\bshooting star\b|\bdoji\b|\bcandle patterns?\b|\bcandlestick\b|\bpatterns?\b)/u',
        ];

        foreach ($scanMatchers as $tool => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                $wanted[] = $tool;
            }
        }

        $wanted = array_values(array_unique($wanted));

        if ($wanted === []) {
            return [];
        }

        return array_values(array_filter(
            self::definitions(),
            fn (array $definition) => in_array($definition['function']['name'] ?? '', $wanted, true),
        ));
    }

    public static function systemGuide(): string
    {
        return implode("\n", [
            '## Chart drawing tools — you CAN plot, modify and remove drawings',
            'You are connected to the chart through tools. Whenever the user asks to mark, plot, scan, remove, change, recolor, move or modify anything on the chart, you MUST call the tools instead of only describing it. After tool results come back, confirm briefly what you actually did using the returned tool names and levels.',
            '- Prefer built-in tools first: fvg_zone, candle_marker, horizontal_line, trend_line, rectangle, long_position, short_position, fib_retracement, price_range, pin_point, text, circle, vertical_line, brush.',
            '- Deterministic scanners — ALWAYS use them instead of scanning candles mentally: scan_fvgs for FVG/imbalance, scan_swings for STH/STL/swing highs/lows, scan_levels for key support and resistance, scan_candle_patterns for bullish/bearish engulfing, hammer, shooting star and doji. Set plot:true when the user asks to mark/plot on the chart; plot:false only for scan-only questions. These tools draw exact levels and return the created drawings; summarize their result and do NOT redraw duplicates. If a scanner returns found:0, say so honestly instead of inventing a level.',
            '- Anchor times MUST be exact unix timestamps in seconds copied verbatim from the first column (`time_epoch`) of the snapshot candles table (or `time_epoch` in the latest/visible lines). Never calculate epoch from dates yourself and never invent timestamps. Anchor prices MUST be realistic numbers from the snapshot or very near the requested level — never invent random prices.',
            '- fvg_zone: 2 anchors = opposite corners of the exact imbalance gap between candle 1 and candle 3. Bearish FVG (candle1.low > candle3.high): [{time: candle1.time, price: candle1.low}, {time: candle3.time, price: candle3.high}]. Bullish FVG (candle1.high < candle3.low): [{time: candle1.time, price: candle1.high}, {time: candle3.time, price: candle3.low}]. Never use candle highs/lows of the middle candle or the full displacement range for the gap edges. settings.direction must be "bearish" or "bullish"; settings.label short text such as "Bearish FVG 3644.3-3643.6".',
            '- candle_marker: 1 anchor {time: candleTime, price: candleHigh/low/close}. settings.direction "bullish", "bearish" or "neutral"; settings.pattern e.g. "bullish_engulfing" or "hammer"; settings.label short text.',
            '- horizontal_line: 1 anchor {time: latestCandleTime, price: level}. Put the label in settings.text (e.g. "STH 3650.5" or "Support 3620") plus settings.color and settings.width if useful.',
            '- long_position / short_position: 3 anchors in order [entry, target, stop]. Use the latest candle time for entry and a future timestamp roughly 10-20 candles ahead of the latest candle for target and stop.',
            '- trend_line, rectangle, circle, fib_retracement, price_range: 2 anchors. pin_point, text, vertical_line, candle_marker, horizontal_line: 1 anchor. text requires settings.text. long_position/short_position: 3 anchors.',
            '- STH/STL/swing requests: call scan_swings with kind "high" for STH, "low" for STL or "both", count below or equal to the number the user asked (default 3), and plot:true when they ask to mark. Key support/resistance requests: call scan_levels with plot:true. Candle pattern requests (bullish engulfing etc.): call scan_candle_patterns with the matching pattern and plot:true. Summarize the exact levels returned by the scanner.',
            '- FVG/imbalance requests: call scan_fvgs with direction (bullish/bearish/any), count (default 1), unused_only:true and plot:true when marking. For "latest unused FVG mark karo" use scan_fvgs({direction:"any", count:1, unused_only:true, plot:true}). If found:0, say honestly that no valid unused FVG exists in the loaded candles. Only use create_drawings manually for an FVG when the user supplies/requests custom coordinates independent of the scan.',
            '- To remove or modify a drawing: if its id is already in the snapshot drawings, use it directly; otherwise call get_drawings first. For relative requests ("last wali hatao", "usko red karo", "label change karo", "neeche shift karo"), use the id or delete_drawings scope "latest" / update_drawing target "latest"; never create a duplicate. Use delete_drawings scope "all" only when the user explicitly asks to clear/remove ALL drawings, and scope "ai" only when they ask to remove all AI/bot drawings.',
            '- update_drawing.patch.points must be the complete replacement anchor list for that tool. patch.settings is merged with existing settings.',
            '- If a tool result has ok:false or an error, read the error, fix the arguments and retry once when possible; otherwise explain briefly in Hinglish what failed.',
            '- After chart actions succeed, summarize what was plotted/changed/removed with key prices or zone edges, and invite the next adjustment. Never claim an action succeeded unless the tool result says ok:true.',
        ]);
    }
}
