<?php

namespace App\Traits;

use Carbon\Carbon;

/**
 * Centralized project timezone helpers.
 * System/DB timestamps stay in UTC; business dates are calculated in the project timezone.
 */
trait WithProjectTimezone
{
    public function getTimezone(): string
    {
        return config('app.timezone', 'UTC');
    }

    public function getCurrentDate(): string
    {
        return Carbon::now($this->getTimezone())->format('Y-m-d');
    }

    public function getCurrentDateTime(): string
    {
        return Carbon::now($this->getTimezone())->format('Y-m-d H:i:s');
    }

    public function parseOrToday(?string $date = null): Carbon
    {
        $tz = $this->getTimezone();

        return $date ? Carbon::parse($date, $tz) : Carbon::now($tz);
    }
}
