<?php

namespace Tests\Feature\Chart;

use App\Models\ChartDrawing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartDrawingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trader = User::factory()->create(['role' => 'trader']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'instrument_key' => 'symbol:2',
            'tool' => 'trend_line',
            'points' => [
                ['time' => 1766610000, 'price' => 46900.5],
                ['time' => 1766613600, 'price' => 47120.25],
            ],
            'settings' => ['color' => '#3b82f6', 'width' => 2],
            'timeframe' => null,
        ], $overrides);
    }

    public function test_guest_cannot_access_drawing_endpoints(): void
    {
        $this->getJson(route('chart.data.drawings.index', ['instrument' => 'symbol:2']))->assertUnauthorized();
        $this->postJson(route('chart.data.drawings.store'), $this->payload())->assertUnauthorized();
    }

    public function test_user_can_create_and_list_drawings_for_an_instrument(): void
    {
        $created = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.store'), $this->payload());

        $created->assertCreated()
            ->assertJsonPath('drawing.tool', 'trend_line')
            ->assertJsonPath('drawing.timeframe', null)
            ->assertJsonPath('drawing.points.0.time', 1766610000)
            ->assertJsonPath('drawing.points.1.price', 47120.25)
            ->assertJsonPath('drawing.settings.color', '#3b82f6')
            ->assertJsonPath('drawing.settings.width', 2);

        $this->assertIsInt($created->json('drawing.id'));

        $this->actingAs($this->trader)
            ->getJson(route('chart.data.drawings.index', ['instrument' => 'symbol:2']))
            ->assertOk()
            ->assertJsonCount(1, 'drawings')
            ->assertJsonPath('drawings.0.id', $created->json('drawing.id'));

        // Drawings are scoped per instrument
        $this->actingAs($this->trader)
            ->getJson(route('chart.data.drawings.index', ['instrument' => 'dataset:1']))
            ->assertOk()
            ->assertJsonCount(0, 'drawings');

        $this->actingAs($this->trader)
            ->getJson(route('chart.data.drawings.index', ['instrument' => 'nonsense']))
            ->assertStatus(422);
    }

    public function test_each_tool_enforces_its_anchor_point_rule(): void
    {
        $twoPoints = [['time' => 1766610000, 'price' => 100], ['time' => 1766610600, 'price' => 110]];
        $threePoints = [...$twoPoints, ['time' => 1766611200, 'price' => 95]];

        $cases = [
            ['tool' => 'trend_line', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'horizontal_line', 'points' => $twoPoints, 'status' => 422],
            ['tool' => 'vertical_line', 'points' => $twoPoints, 'status' => 422],
            ['tool' => 'price_range', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'long_position', 'points' => $twoPoints, 'status' => 422],
            ['tool' => 'short_position', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'fib_retracement', 'points' => $threePoints, 'status' => 422],
            ['tool' => 'pin_point', 'points' => $twoPoints, 'status' => 422],
            ['tool' => 'fvg_zone', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'candle_marker', 'points' => $twoPoints, 'status' => 422],
            ['tool' => 'rectangle', 'points' => $threePoints, 'status' => 422],
            ['tool' => 'circle', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'brush', 'points' => [$twoPoints[0]], 'status' => 422],
            ['tool' => 'text', 'points' => $twoPoints, 'status' => 422, 'settings' => ['text' => 'Note']],
        ];

        foreach ($cases as $case) {
            $this->actingAs($this->trader)
                ->postJson(route('chart.data.drawings.store'), $this->payload(array_merge(['settings' => []], $case)))
                ->assertStatus($case['status']);
        }

        $valid = [
            ['tool' => 'horizontal_line', 'points' => [$twoPoints[0]]],
            ['tool' => 'vertical_line', 'points' => [$twoPoints[0]]],
            ['tool' => 'pin_point', 'points' => [$twoPoints[0]]],
            ['tool' => 'fvg_zone', 'points' => $twoPoints],
            ['tool' => 'candle_marker', 'points' => [$twoPoints[0]]],
            ['tool' => 'brush', 'points' => $threePoints],
            ['tool' => 'long_position', 'points' => $threePoints],
            ['tool' => 'short_position', 'points' => $threePoints],
        ];

        foreach ($valid as $case) {
            $this->actingAs($this->trader)
                ->postJson(route('chart.data.drawings.store'), $this->payload(array_merge(['settings' => []], $case)))
                ->assertCreated();
        }
    }

    public function test_text_tool_requires_a_text_setting(): void
    {
        $point = [['time' => 1766610000, 'price' => 46900]];

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['tool' => 'text', 'points' => $point, 'settings' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.text');

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['tool' => 'text', 'points' => $point, 'settings' => ['text' => '  Breakout retest  ', 'color' => '#2563eb']]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.text', 'Breakout retest');
    }

    public function test_invalid_points_settings_and_tool_are_rejected(): void
    {
        $bad = [
            ['points' => [['time' => 1766610000, 'price' => 'abc'], ['time' => 1766610600, 'price' => 2]]],
            ['points' => [['time' => -5, 'price' => 10], ['time' => 1766610600, 'price' => 2]]],
            ['points' => [['time' => 1766610000, 'price' => 0], ['time' => 1766610600, 'price' => 2]]],
            ['points' => 'not-an-array'],
            ['settings' => ['color' => 'red']],
            ['settings' => ['width' => 9]],
            ['settings' => ['fontSize' => 4]],
            ['settings' => ['fill' => 'maybe']],
            ['tool' => 'laser_pointer'],
            ['instrument_key' => 'exchange:2'],
        ];

        foreach ($bad as $override) {
            $this->actingAs($this->trader)
                ->postJson(route('chart.data.drawings.store'), $this->payload($override))
                ->assertStatus(422);
        }

        $this->assertSame(0, ChartDrawing::count());
    }

    public function test_unknown_setting_keys_are_dropped(): void
    {
        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'settings' => ['color' => '#3B82F6', 'width' => '3', 'foo' => 'bar', 'text' => 'ignored for trend lines'],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings', ['color' => '#3b82f6', 'width' => 3]);
    }

    public function test_fill_toggle_is_boolean_and_survives_partial_updates(): void
    {
        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'rectangle',
                'settings' => ['color' => '#3b82f6', 'width' => 2, 'fill' => false],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.fill', false)
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['fill' => true, 'width' => 4]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.fill', true)
            ->assertJsonPath('drawing.settings.width', 4)
            ->assertJsonPath('drawing.settings.color', '#3b82f6');

        // "0" / "1" strings are normalised to real booleans
        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['fill' => '0']])
            ->assertOk()
            ->assertJsonPath('drawing.settings.fill', false);
    }

    public function test_drawing_hidden_flag_is_validated_and_persisted_for_any_tool(): void
    {
        $created = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.store'), $this->payload([
            'settings' => ['color' => '#3b82f6', 'width' => 2, 'hidden' => true],
        ]));

        $created->assertCreated()
            ->assertJsonPath('drawing.settings.hidden', true)
            ->assertJsonPath('drawing.settings.color', '#3b82f6');

        $id = $created->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['hidden' => false]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.hidden', false)
            ->assertJsonPath('drawing.settings.color', '#3b82f6');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['hidden' => 'maybe']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.hidden');
    }

    public function test_drawing_lock_flag_is_validated_and_persisted_for_any_tool(): void
    {
        $created = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.store'), $this->payload([
            'settings' => ['color' => '#3b82f6', 'width' => 2, 'locked' => true],
        ]));

        $created->assertCreated()
            ->assertJsonPath('drawing.settings.locked', true)
            ->assertJsonPath('drawing.settings.color', '#3b82f6');

        $id = $created->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['locked' => false]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.locked', false)
            ->assertJsonPath('drawing.settings.color', '#3b82f6');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['locked' => 'maybe']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.locked');
    }

    public function test_rectangle_extend_and_price_label_settings_are_validated_and_persisted(): void
    {
        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'rectangle',
                'settings' => ['extendLeft' => true, 'extendRight' => '1', 'showPriceLabels' => false],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.extendLeft', true)
            ->assertJsonPath('drawing.settings.extendRight', true)
            ->assertJsonPath('drawing.settings.showPriceLabels', false)
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), [
                'settings' => ['extendLeft' => '0', 'extendRight' => false, 'showPriceLabels' => true],
            ])
            ->assertOk()
            ->assertJsonPath('drawing.settings.extendLeft', false)
            ->assertJsonPath('drawing.settings.extendRight', false)
            ->assertJsonPath('drawing.settings.showPriceLabels', true);

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), [
                'settings' => ['extendRight' => 'maybe'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.extendRight');
    }

    public function test_line_and_pin_custom_text_alignment_is_validated_and_persisted(): void
    {
        $point = [['time' => 1766610000, 'price' => 46900]];

        $lineId = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'horizontal_line',
                'points' => $point,
                'settings' => ['text' => '  Daily high  ', 'textAlign' => 'center'],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.text', 'Daily high')
            ->assertJsonPath('drawing.settings.textAlign', 'center')
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $lineId), [
                'settings' => ['text' => '', 'textAlign' => 'left'],
            ])
            ->assertOk()
            ->assertJsonPath('drawing.settings.text', '')
            ->assertJsonPath('drawing.settings.textAlign', 'left');

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'pin_point',
                'points' => $point,
                'settings' => ['text' => 'Breakout retest', 'textAlign' => 'right'],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.text', 'Breakout retest')
            ->assertJsonPath('drawing.settings.textAlign', 'right');

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'vertical_line',
                'points' => $point,
                'settings' => ['textAlign' => 'top'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.textAlign');

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'vertical_line',
                'points' => $point,
                'settings' => ['text' => str_repeat('a', 121)],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('settings.text');
    }

    public function test_text_note_content_and_font_size_can_be_updated(): void
    {
        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'text',
                'points' => [['time' => 1766610000, 'price' => 46900]],
                'settings' => ['text' => 'Old note', 'color' => '#2563eb'],
            ]))
            ->assertCreated()
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['text' => 'New note', 'fontSize' => 18]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.text', 'New note')
            ->assertJsonPath('drawing.settings.fontSize', 18)
            ->assertJsonPath('drawing.settings.color', '#2563eb');
    }

    public function test_fibonacci_levels_can_be_customized_and_persisted(): void
    {
        $points = [
            ['time' => 1766610000, 'price' => 46900],
            ['time' => 1766613600, 'price' => 47300],
        ];

        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'fib_retracement',
                'points' => $points,
                'settings' => ['color' => '#f59e0b', 'fill' => true, 'fibLevels' => [1.618, 0, 0.5, 0.5, '0.618']],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.fibLevels', [0, 0.5, 0.618, 1.618])
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['fibLevels' => [2.618, 0, 1]]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.fibLevels', [0, 1, 2.618])
            ->assertJsonPath('drawing.settings.color', '#f59e0b')
            ->assertJsonPath('drawing.settings.fill', true);

        $this->actingAs($this->trader)
            ->getJson(route('chart.data.drawings.index', ['instrument' => 'symbol:2']))
            ->assertOk()
            ->assertJsonPath('drawings.0.settings.fibLevels', [0, 1, 2.618]);
    }

    public function test_fibonacci_levels_are_validated(): void
    {
        $points = [
            ['time' => 1766610000, 'price' => 46900],
            ['time' => 1766613600, 'price' => 47300],
        ];

        $badLevels = [
            [],
            'not-an-array',
            [0, 'abc', 1],
            [0, 101],
            [-101],
            ['a' => 0.5],
            array_fill(0, 25, 0.5),
        ];

        foreach ($badLevels as $levels) {
            $this->actingAs($this->trader)
                ->postJson(route('chart.data.drawings.store'), $this->payload([
                    'tool' => 'fib_retracement',
                    'points' => $points,
                    'settings' => ['fibLevels' => $levels],
                ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('settings.fibLevels');
        }

        $this->assertSame(0, ChartDrawing::count());
    }

    public function test_pin_point_visibility_settings_can_be_toggled_and_persisted(): void
    {
        $point = [['time' => 1766610000, 'price' => 46900]];

        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'pin_point',
                'points' => $point,
                'settings' => ['color' => '#0891b2', 'width' => 1, 'showPrice' => false, 'showDate' => true, 'showTime' => false, 'labelBg' => '#F8FAFC', 'labelPosition' => 'bottom', 'showHLine' => true, 'showVLine' => true, 'hLineColor' => '#FF0000', 'vLineColor' => '#00FF00'],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.showPrice', false)
            ->assertJsonPath('drawing.settings.showDate', true)
            ->assertJsonPath('drawing.settings.showTime', false)
            ->assertJsonPath('drawing.settings.labelBg', '#f8fafc')
            ->assertJsonPath('drawing.settings.labelPosition', 'bottom')
            ->assertJsonPath('drawing.settings.showHLine', true)
            ->assertJsonPath('drawing.settings.showVLine', true)
            ->assertJsonPath('drawing.settings.hLineColor', '#ff0000')
            ->assertJsonPath('drawing.settings.vLineColor', '#00ff00')
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['showPrice' => true, 'showTime' => true, 'labelPosition' => 'left', 'showHLine' => false, 'vLineColor' => '#0000FF']])
            ->assertOk()
            ->assertJsonPath('drawing.settings.showPrice', true)
            ->assertJsonPath('drawing.settings.showDate', true)
            ->assertJsonPath('drawing.settings.showTime', true)
            ->assertJsonPath('drawing.settings.labelBg', '#f8fafc')
            ->assertJsonPath('drawing.settings.labelPosition', 'left')
            ->assertJsonPath('drawing.settings.showHLine', false)
            ->assertJsonPath('drawing.settings.showVLine', true)
            ->assertJsonPath('drawing.settings.hLineColor', '#ff0000')
            ->assertJsonPath('drawing.settings.vLineColor', '#0000ff')
            ->assertJsonPath('drawing.settings.color', '#0891b2');

        foreach ([['showDate' => 'maybe'], ['labelBg' => 'blue'], ['labelPosition' => 'center'], ['showHLine' => 'nope'], ['vLineColor' => 'red']] as $bad) {
            $this->actingAs($this->trader)
                ->putJson(route('chart.data.drawings.update', $id), ['settings' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('settings.'.array_key_first($bad));
        }
    }

    public function test_price_range_customization_settings_are_persisted_and_validated(): void
    {
        $points = [
            ['time' => 1766610000, 'price' => 46900],
            ['time' => 1766613600, 'price' => 47300],
        ];

        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'price_range',
                'points' => $points,
                'settings' => [
                    'color' => '#0891B2',
                    'width' => 3,
                    'fill' => false,
                    'autoColor' => false,
                    'showDiagonal' => false,
                    'showLabel' => true,
                    'showPercent' => false,
                    'showPoints' => true,
                    'showPriceDiff' => false,
                    'showBars' => true,
                    'showDuration' => false,
                    'labelPosition' => 'inside',
                    'label' => 'Swing range',
                ],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.color', '#0891b2')
            ->assertJsonPath('drawing.settings.width', 3)
            ->assertJsonPath('drawing.settings.fill', false)
            ->assertJsonPath('drawing.settings.autoColor', false)
            ->assertJsonPath('drawing.settings.showDiagonal', false)
            ->assertJsonPath('drawing.settings.showLabel', true)
            ->assertJsonPath('drawing.settings.showPercent', false)
            ->assertJsonPath('drawing.settings.showPoints', true)
            ->assertJsonPath('drawing.settings.showPriceDiff', false)
            ->assertJsonPath('drawing.settings.showBars', true)
            ->assertJsonPath('drawing.settings.showDuration', false)
            ->assertJsonPath('drawing.settings.labelPosition', 'inside')
            ->assertJsonPath('drawing.settings.label', 'Swing range')
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['autoColor' => true, 'labelPosition' => 'bottom', 'showLabel' => false, 'label' => '']])
            ->assertOk()
            ->assertJsonPath('drawing.settings.autoColor', true)
            ->assertJsonPath('drawing.settings.labelPosition', 'bottom')
            ->assertJsonPath('drawing.settings.showLabel', false)
            ->assertJsonPath('drawing.settings.label', '')
            ->assertJsonPath('drawing.settings.color', '#0891b2');

        foreach ([['autoColor' => 'maybe'], ['showDiagonal' => 'nope'], ['labelPosition' => 'right'], ['label' => str_repeat('x', 81)]] as $bad) {
            $this->actingAs($this->trader)
                ->putJson(route('chart.data.drawings.update', $id), ['settings' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('settings.'.array_key_first($bad));
        }
    }

    public function test_position_size_and_risk_reward_settings_are_validated(): void
    {
        $points = [
            ['time' => 1766610000, 'price' => 46900],
            ['time' => 1766613600, 'price' => 47300],
            ['time' => 1766613600, 'price' => 46700],
        ];

        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'long_position',
                'points' => $points,
                'settings' => ['color' => '#10b981', 'width' => 1, 'amount' => 2500.5, 'slMode' => 'points', 'tpMode' => 'amount', 'showLabels' => false, 'showAxisLabels' => false],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.amount', 2500.5)
            ->assertJsonPath('drawing.settings.slMode', 'points')
            ->assertJsonPath('drawing.settings.tpMode', 'amount')
            ->assertJsonPath('drawing.settings.showLabels', false)
            ->assertJsonPath('drawing.settings.showAxisLabels', false)
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['amount' => 5000, 'tpMode' => 'percent', 'showAxisLabels' => true]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.amount', 5000)
            ->assertJsonPath('drawing.settings.slMode', 'points')
            ->assertJsonPath('drawing.settings.tpMode', 'percent')
            ->assertJsonPath('drawing.settings.showLabels', false)
            ->assertJsonPath('drawing.settings.showAxisLabels', true);

        $bad = [
            ['settings' => ['amount' => 0]],
            ['settings' => ['amount' => -10]],
            ['settings' => ['amount' => 'abc']],
            ['settings' => ['slMode' => 'pips']],
            ['settings' => ['tpMode' => 'ratio']],
            ['settings' => ['showLabels' => 'maybe']],
            ['settings' => ['showAxisLabels' => 'nope']],
        ];

        foreach ($bad as $override) {
            $this->actingAs($this->trader)
                ->putJson(route('chart.data.drawings.update', $id), $override)
                ->assertStatus(422);
        }
    }

    public function test_position_quantity_and_leverage_settings_are_validated(): void
    {
        $points = [
            ['time' => 1766610000, 'price' => 3630],
            ['time' => 1766613600, 'price' => 3666],
            ['time' => 1766613600, 'price' => 3612],
        ];

        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload([
                'tool' => 'long_position',
                'points' => $points,
                'settings' => ['qty' => 2.5, 'leverage' => 10.5],
            ]))
            ->assertCreated()
            ->assertJsonPath('drawing.settings.qty', 2.5)
            ->assertJsonPath('drawing.settings.leverage', 10.5)
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['settings' => ['qty' => 0.125, 'leverage' => 100]])
            ->assertOk()
            ->assertJsonPath('drawing.settings.qty', 0.125)
            ->assertJsonPath('drawing.settings.leverage', 100);

        $bad = [
            ['settings' => ['qty' => 0], 'key' => 'qty'],
            ['settings' => ['qty' => -2], 'key' => 'qty'],
            ['settings' => ['qty' => 'abc'], 'key' => 'qty'],
            ['settings' => ['qty' => 1e13], 'key' => 'qty'],
            ['settings' => ['leverage' => 0.5], 'key' => 'leverage'],
            ['settings' => ['leverage' => 1001], 'key' => 'leverage'],
            ['settings' => ['leverage' => 'abc'], 'key' => 'leverage'],
        ];

        foreach ($bad as $case) {
            $this->actingAs($this->trader)
                ->putJson(route('chart.data.drawings.update', $id), ['settings' => $case['settings']])
                ->assertStatus(422)
                ->assertJsonValidationErrors('settings.'.$case['key']);
        }
    }

    public function test_timeframe_scope_is_normalized_on_create(): void
    {
        $cases = [
            [null, null],
            ['', null],
            ['60m', '1h'],
            ['7m', '7m'],
            ['2w', '2W'],
            ['1D', '1D'],
        ];

        foreach ($cases as [$input, $expected]) {
            $this->actingAs($this->trader)
                ->postJson(route('chart.data.drawings.store'), $this->payload(['timeframe' => $input]))
                ->assertCreated()
                ->assertJsonPath('drawing.timeframe', $expected);
        }

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['timeframe' => '5x']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeframe');
    }

    public function test_user_can_update_points_settings_and_scope(): void
    {
        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload())
            ->json('drawing.id');

        $newPoints = [
            ['time' => 1766610000, 'price' => 47000],
            ['time' => 1766617200, 'price' => 47500.75],
        ];

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), [
                'points' => $newPoints,
                'settings' => ['width' => 3],
                'timeframe' => '15m',
            ])
            ->assertOk()
            ->assertJsonPath('drawing.points.1.price', 47500.75)
            ->assertJsonPath('drawing.settings.color', '#3b82f6') // untouched keys survive a partial settings update
            ->assertJsonPath('drawing.settings.width', 3)
            ->assertJsonPath('drawing.timeframe', '15m');

        // Only the scope can be cleared back to "all timeframes"
        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $id), ['timeframe' => null])
            ->assertOk()
            ->assertJsonPath('drawing.timeframe', null)
            ->assertJsonPath('drawing.settings.width', 3);
    }

    public function test_user_can_delete_own_drawing(): void
    {
        $id = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload())
            ->json('drawing.id');

        $this->actingAs($this->trader)
            ->deleteJson(route('chart.data.drawings.destroy', $id))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertSame(0, ChartDrawing::count());

        $this->actingAs($this->trader)
            ->deleteJson(route('chart.data.drawings.destroy', $id))
            ->assertNotFound();
    }

    public function test_drawings_are_private_to_their_owner(): void
    {
        $owner = User::factory()->create(['role' => 'trader']);
        $other = User::factory()->create(['role' => 'trader']);

        $id = $this->actingAs($owner)
            ->postJson(route('chart.data.drawings.store'), $this->payload())
            ->json('drawing.id');

        $this->actingAs($other)
            ->getJson(route('chart.data.drawings.index', ['instrument' => 'symbol:2']))
            ->assertOk()
            ->assertJsonCount(0, 'drawings');

        $this->actingAs($other)
            ->putJson(route('chart.data.drawings.update', $id), ['points' => [['time' => 1, 'price' => 1], ['time' => 2, 'price' => 2]]])
            ->assertNotFound();

        $this->actingAs($other)
            ->deleteJson(route('chart.data.drawings.destroy', $id))
            ->assertNotFound();

        $this->assertDatabaseHas('chart_drawings', ['id' => $id, 'user_id' => $owner->id]);
    }

    public function test_brush_point_limit_is_enforced(): void
    {
        config()->set('market.chart.drawings.max_brush_points', 4);

        $points = [];

        for ($i = 0; $i < 5; $i++) {
            $points[] = ['time' => 1766610000 + $i * 60, 'price' => 100 + $i];
        }

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['tool' => 'brush', 'points' => $points, 'settings' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('points');

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['tool' => 'brush', 'points' => array_slice($points, 0, 4), 'settings' => []]))
            ->assertCreated();
    }

    public function test_drawing_limit_per_instrument_is_enforced(): void
    {
        config()->set('market.chart.drawings.max_per_instrument', 2);

        $this->actingAs($this->trader)->postJson(route('chart.data.drawings.store'), $this->payload())->assertCreated();
        $this->actingAs($this->trader)->postJson(route('chart.data.drawings.store'), $this->payload())->assertCreated();

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('instrument_key');

        // A different instrument still has its own budget
        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.store'), $this->payload(['instrument_key' => 'dataset:7']))
            ->assertCreated();
    }

    public function test_ai_can_batch_create_marked_drawings_with_metadata(): void
    {
        $response = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.batch.store'), [
            'instrument_key' => 'symbol:2',
            'source' => 'ai',
            'group_id' => 'scan-fvg-1',
            'drawings' => [
                [
                    'tool' => 'fvg_zone',
                    'points' => [
                        ['time' => 1766610000, 'price' => 100.5],
                        ['time' => 1766613600, 'price' => 102.25],
                    ],
                    'settings' => ['direction' => 'bullish', 'label' => 'FVG 0.5', 'fill' => true],
                    'timeframe' => '5m',
                    'label' => 'Bullish FVG',
                ],
                [
                    'tool' => 'candle_marker',
                    'points' => [['time' => 1766610600, 'price' => 101]],
                    'settings' => ['direction' => 'bearish', 'pattern' => 'hammer', 'label' => 'Hammer'],
                ],
            ],
        ]);

        $response->assertCreated()->assertJsonCount(2, 'drawings')
            ->assertJsonPath('drawings.0.tool', 'fvg_zone')
            ->assertJsonPath('drawings.0.source', 'ai')
            ->assertJsonPath('drawings.0.group_id', 'scan-fvg-1')
            ->assertJsonPath('drawings.0.label', 'Bullish FVG')
            ->assertJsonPath('drawings.0.settings.direction', 'bullish')
            ->assertJsonPath('drawings.0.settings.label', 'FVG 0.5')
            ->assertJsonPath('drawings.1.tool', 'candle_marker')
            ->assertJsonPath('drawings.1.source', 'ai')
            ->assertJsonPath('drawings.1.group_id', 'scan-fvg-1')
            ->assertJsonPath('drawings.1.settings.direction', 'bearish')
            ->assertJsonPath('drawings.1.settings.pattern', 'hammer');

        $this->assertNotNull($response->json('drawings.0.created_at'));

        $this->assertDatabaseHas('chart_drawings', [
            'tool' => 'fvg_zone',
            'source' => 'ai',
            'group_id' => 'scan-fvg-1',
            'label' => 'Bullish FVG',
        ]);
    }

    public function test_batch_create_is_atomic_and_validates_ai_tool_settings(): void
    {
        $response = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.batch.store'), [
            'instrument_key' => 'symbol:2',
            'drawings' => [
                [
                    'tool' => 'fvg_zone',
                    'points' => [
                        ['time' => 1766610000, 'price' => 100],
                        ['time' => 1766613600, 'price' => 102],
                    ],
                    'settings' => ['direction' => 'sideways'],
                ],
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('settings.direction');
        $this->assertDatabaseCount('chart_drawings', 0);

        $this->actingAs($this->trader)->postJson(route('chart.data.drawings.batch.store'), [
            'instrument_key' => 'symbol:2',
            'drawings' => [
                [
                    'tool' => 'fvg_zone',
                    'points' => [
                        ['time' => 1766610000, 'price' => 100],
                        ['time' => 1766613600, 'price' => 102],
                    ],
                    'settings' => ['direction' => 'bullish'],
                ],
                [
                    'tool' => 'fvg_zone',
                    'points' => [['time' => 1766610000, 'price' => 100]],
                    'settings' => [],
                ],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('points');

        $this->assertDatabaseCount('chart_drawings', 0);
    }

    public function test_batch_delete_removes_only_owned_ids_and_update_can_restore_metadata(): void
    {
        $created = $this->actingAs($this->trader)->postJson(route('chart.data.drawings.batch.store'), [
            'instrument_key' => 'symbol:2',
            'source' => 'ai',
            'group_id' => 'scan-1',
            'drawings' => [
                [
                    'tool' => 'fvg_zone',
                    'points' => [
                        ['time' => 1766610000, 'price' => 100],
                        ['time' => 1766613600, 'price' => 102],
                    ],
                    'settings' => ['direction' => 'bearish'],
                ],
                [
                    'tool' => 'candle_marker',
                    'points' => [['time' => 1766610600, 'price' => 101]],
                    'settings' => ['direction' => 'neutral'],
                ],
            ],
        ])->assertCreated();

        $ids = collect($created->json('drawings'))->pluck('id')->all();

        $other = User::factory()->create(['role' => 'trader']);
        $foreign = $this->actingAs($other)->postJson(route('chart.data.drawings.store'), $this->payload())->assertCreated()->json('drawing.id');

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $ids[0]), [
                'settings' => ['direction' => 'bullish', 'label' => 'Updated'],
                'label' => 'Edited by AI',
            ])
            ->assertOk()
            ->assertJsonPath('drawing.label', 'Edited by AI')
            ->assertJsonPath('drawing.settings.direction', 'bullish');

        $this->actingAs($this->trader)
            ->deleteJson(route('chart.data.drawings.batch.destroy'), ['ids' => [$ids[0], $foreign]])
            ->assertOk()
            ->assertJsonPath('deleted', 1);

        $this->assertDatabaseMissing('chart_drawings', ['id' => $ids[0]]);
        $this->assertDatabaseHas('chart_drawings', ['id' => $ids[1]]);
        $this->assertDatabaseHas('chart_drawings', ['id' => $foreign, 'user_id' => $other->id]);

        $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.batch.store'), ['instrument_key' => 'symbol:2', 'drawings' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('drawings');
    }

    public function test_all_14_drawing_tools_accept_full_customization_settings_and_updates_preserve_them(): void
    {
        $p1 = ['time' => 1766610000, 'price' => 100.5];
        $p2 = ['time' => 1766610600, 'price' => 112.25];
        $p3 = ['time' => 1766611200, 'price' => 94.75];

        $drawings = [
            ['tool' => 'trend_line', 'points' => [$p1, $p2], 'settings' => ['color' => '#112233', 'width' => 4, 'locked' => true]],
            ['tool' => 'horizontal_line', 'points' => [$p1], 'settings' => ['color' => '#223344', 'width' => 3, 'text' => 'My custom level text', 'textAlign' => 'left']],
            ['tool' => 'vertical_line', 'points' => [$p1], 'settings' => ['color' => '#334455', 'width' => 2, 'text' => 'Session open', 'textAlign' => 'center']],
            ['tool' => 'price_range', 'points' => [$p1, $p2], 'settings' => ['color' => '#445566', 'width' => 2, 'fill' => true, 'autoColor' => false, 'showDiagonal' => false, 'showLabel' => true, 'labelPosition' => 'inside', 'label' => 'Custom range', 'showPercent' => false, 'showPoints' => false, 'showPriceDiff' => false, 'showBars' => false, 'showDuration' => false]],
            ['tool' => 'long_position', 'points' => [$p1, $p2, $p3], 'settings' => ['color' => '#10b981', 'qty' => 0.05, 'leverage' => 200, 'amount' => 500, 'slMode' => 'percent', 'tpMode' => 'amount', 'showLabels' => false, 'showAxisLabels' => false]],
            ['tool' => 'short_position', 'points' => [$p1, $p2, $p3], 'settings' => ['qty' => 0.02, 'leverage' => 50, 'slMode' => 'points', 'tpMode' => 'percent', 'showLabels' => true, 'showAxisLabels' => true]],
            ['tool' => 'fib_retracement', 'points' => [$p1, $p2], 'settings' => ['color' => '#f59e0b', 'width' => 2, 'fill' => false, 'fibLevels' => [0, 0.5, 1, 1.618]]],
            ['tool' => 'rectangle', 'points' => [$p1, $p2], 'settings' => ['color' => '#3b82f6', 'width' => 3, 'fill' => false, 'extendLeft' => true, 'extendRight' => false, 'showPriceLabels' => false]],
            ['tool' => 'circle', 'points' => [$p1, $p2], 'settings' => ['color' => '#a855f7', 'width' => 2, 'fill' => true]],
            ['tool' => 'brush', 'points' => [$p1, $p2, $p3], 'settings' => ['color' => '#0f172a', 'width' => 3]],
            ['tool' => 'pin_point', 'points' => [$p1], 'settings' => ['color' => '#0891b2', 'width' => 2, 'text' => 'Pin custom text', 'textAlign' => 'center', 'showPrice' => false, 'showDate' => true, 'showTime' => false, 'labelBg' => '#123456', 'labelPosition' => 'left', 'showHLine' => true, 'showVLine' => true, 'hLineColor' => '#abcdef', 'vLineColor' => '#fedcba']],
            ['tool' => 'fvg_zone', 'points' => [$p1, $p2], 'settings' => ['color' => '#dc3232', 'width' => 1, 'fill' => true, 'direction' => 'bearish', 'label' => 'Custom FVG label', 'extendRight' => false, 'fillOpacity' => 42, 'midline' => true]],
            ['tool' => 'candle_marker', 'points' => [$p1], 'settings' => ['color' => '#f59e0b', 'width' => 1, 'direction' => 'neutral', 'pattern' => 'my_pattern', 'label' => 'Custom Pattern']],
            ['tool' => 'text', 'points' => [$p1], 'settings' => ['color' => '#2563eb', 'fontSize' => 28, 'text' => 'My custom note that can be long enough']],
        ];

        $created = $this->actingAs($this->trader)
            ->postJson(route('chart.data.drawings.batch.store'), [
                'instrument_key' => 'symbol:2',
                'source' => 'ai',
                'drawings' => $drawings,
            ])
            ->assertCreated()
            ->assertJsonCount(14, 'drawings');

        $byTool = collect($created->json('drawings'))->keyBy('tool');

        $this->assertSame(4, $byTool['trend_line']['settings']['width']);
        $this->assertTrue($byTool['trend_line']['settings']['locked']);
        $this->assertSame('My custom level text', $byTool['horizontal_line']['settings']['text']);
        $this->assertSame('left', $byTool['horizontal_line']['settings']['textAlign']);
        $this->assertSame('inside', $byTool['price_range']['settings']['labelPosition']);
        $this->assertSame('Custom range', $byTool['price_range']['settings']['label']);
        $this->assertFalse($byTool['price_range']['settings']['autoColor']);
        $this->assertEqualsWithDelta(200.0, (float) $byTool['long_position']['settings']['leverage'], 0.0001);
        $this->assertSame('amount', $byTool['long_position']['settings']['tpMode']);
        $this->assertFalse($byTool['long_position']['settings']['showAxisLabels']);
        $this->assertSame([0.0, 0.5, 1.0, 1.618], array_map('floatval', $byTool['fib_retracement']['settings']['fibLevels']));
        $this->assertFalse($byTool['rectangle']['settings']['extendRight']);
        $this->assertTrue($byTool['rectangle']['settings']['extendLeft']);
        $this->assertFalse($byTool['rectangle']['settings']['showPriceLabels']);
        $this->assertTrue($byTool['circle']['settings']['fill']);
        $this->assertCount(3, $byTool['brush']['points']);
        $this->assertSame('#123456', $byTool['pin_point']['settings']['labelBg']);
        $this->assertSame('left', $byTool['pin_point']['settings']['labelPosition']);
        $this->assertTrue($byTool['pin_point']['settings']['showHLine']);
        $this->assertTrue($byTool['pin_point']['settings']['showVLine']);
        $this->assertSame('#fedcba', $byTool['pin_point']['settings']['vLineColor']);
        $this->assertFalse($byTool['fvg_zone']['settings']['extendRight']);
        $this->assertTrue($byTool['fvg_zone']['settings']['midline']);
        $this->assertEqualsWithDelta(42.0, (float) $byTool['fvg_zone']['settings']['fillOpacity'], 0.01);
        $this->assertSame('my_pattern', $byTool['candle_marker']['settings']['pattern']);
        $this->assertSame(28, $byTool['text']['settings']['fontSize']);
        $this->assertSame('My custom note that can be long enough', $byTool['text']['settings']['text']);

        $fvgId = $byTool['fvg_zone']['id'];

        $this->actingAs($this->trader)
            ->putJson(route('chart.data.drawings.update', $fvgId), ['settings' => ['color' => '#000000']])
            ->assertOk()
            ->assertJsonPath('drawing.settings.color', '#000000')
            ->assertJsonPath('drawing.settings.extendRight', false)
            ->assertJsonPath('drawing.settings.midline', true)
            ->assertJsonPath('drawing.settings.fillOpacity', 42);
    }
}
