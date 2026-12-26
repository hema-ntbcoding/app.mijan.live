<?php

namespace Tests\Unit\MarketData;

use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Support\MarketData\Timeframe;
use Tests\TestCase;

class TimeframeTest extends TestCase
{
    public function test_parses_standard_tokens(): void
    {
        $m1 = Timeframe::parse('1m');
        $this->assertSame('1m', $m1->token);
        $this->assertSame(1, $m1->minutes);
        $this->assertTrue($m1->isIntraday());

        $h4 = Timeframe::parse('4h');
        $this->assertSame('4h', $h4->token);
        $this->assertSame(240, $h4->minutes);
        $this->assertSame(4, $h4->amount);
        $this->assertTrue($h4->isIntraday());

        $d1 = Timeframe::parse('1D');
        $this->assertSame('1D', $d1->token);
        $this->assertSame(1440, $d1->minutes);
        $this->assertSame('d', $d1->unit);
        $this->assertFalse($d1->isIntraday());

        $w1 = Timeframe::parse('1W');
        $this->assertSame('1W', $w1->token);
        $this->assertSame(10080, $w1->minutes);
        $this->assertSame('w', $w1->unit);
        $this->assertFalse($w1->isIntraday());

        $s1 = Timeframe::parse('1s');
        $this->assertSame('1s', $s1->token);
        $this->assertSame(1, $s1->durationSeconds);
        $this->assertTrue($s1->isSeconds());
    }

    public function test_parses_custom_tokens_within_limits(): void
    {
        $this->assertSame('7m', Timeframe::parse('7m')->token);
        $this->assertSame(7, Timeframe::parse('7m')->minutes);

        $this->assertSame('90m', Timeframe::parse('90m')->token);
        $this->assertSame(90, Timeframe::parse('90m')->minutes);

        $this->assertSame('3h', Timeframe::parse('3h')->token);
        $this->assertSame(180, Timeframe::parse('3h')->minutes);

        $d2 = Timeframe::parse('2d');
        $this->assertSame('2D', $d2->token);
        $this->assertSame(2880, $d2->minutes);
        $this->assertFalse($d2->isIntraday());

        $w2 = Timeframe::parse('2w');
        $this->assertSame('2W', $w2->token);
        $this->assertSame(20160, $w2->minutes);
    }

    public function test_aliases_tokens_that_match_a_standard_minute_length(): void
    {
        $this->assertSame('1h', Timeframe::parse('60m')->token);
        $this->assertSame('4h', Timeframe::parse('240m')->token);
        $this->assertSame('1D', Timeframe::parse('24h')->token);
        $this->assertSame('1W', Timeframe::parse('7D')->token);
    }

    public function test_rejects_invalid_tokens(): void
    {
        foreach (['', 'abc', '0m', '5x', '1.5h'] as $bad) {
            try {
                Timeframe::parse($bad);
                $this->fail("Timeframe [$bad] should have been rejected.");
            } catch (UnsupportedTimeframeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_parses_calendar_month_and_year_tokens_case_sensitively(): void
    {
        $twoMonths = Timeframe::parse('2M');
        $this->assertSame('2M', $twoMonths->token);
        $this->assertSame('M', $twoMonths->unit);
        $this->assertSame(2, $twoMonths->amount);
        $this->assertSame(86400, $twoMonths->minutes);
        $this->assertFalse($twoMonths->isIntraday());

        // Lowercase m stays minutes — 2m and 2M are different tokens.
        $twoMinutes = Timeframe::parse('2m');
        $this->assertSame('2m', $twoMinutes->token);
        $this->assertSame('m', $twoMinutes->unit);
        $this->assertSame(2, $twoMinutes->minutes);

        $oneYear = Timeframe::parse('1Y');
        $this->assertSame('1Y', $oneYear->token);
        $this->assertSame('Y', $oneYear->unit);
        $this->assertSame(525600, $oneYear->minutes);
        $this->assertSame('2Y', Timeframe::parse('2y')->token);

        foreach (['121M', '21Y'] as $tooBig) {
            try {
                Timeframe::parse($tooBig);
                $this->fail("Calendar timeframe [$tooBig] should have been rejected.");
            } catch (UnsupportedTimeframeException $e) {
                $this->assertStringContainsString('outside the allowed range', $e->getMessage());
            }
        }
    }

    public function test_rejects_custom_timeframes_outside_limits_or_when_disabled(): void
    {
        try {
            Timeframe::parse('9999W');
            $this->fail('Out of range custom timeframe was accepted.');
        } catch (UnsupportedTimeframeException $e) {
            $this->assertStringContainsString('outside the allowed range', $e->getMessage());
        }

        config()->set('market.custom_timeframes.enabled', false);

        try {
            Timeframe::parse('7m');
            $this->fail('Custom timeframe was accepted while disabled.');
        } catch (UnsupportedTimeframeException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }

        // Standard timeframes keep working
        $this->assertSame('5m', Timeframe::parse('5m')->token);
    }

    public function test_base_timeframe_comes_from_config(): void
    {
        $this->assertSame('1m', Timeframe::base()->token);

        config()->set('market.base_timeframe', '5m');

        $this->assertSame('5m', Timeframe::base()->token);
        $this->assertSame(5, Timeframe::base()->minutes);
    }
}
