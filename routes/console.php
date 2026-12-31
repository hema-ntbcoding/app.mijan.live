<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Paper engine tick loop: SL/TP triggers, stop-out and equity cache stay current even with no browser open.
Schedule::command('paper:mark-to-market')->everyFiveSeconds()->withoutOverlapping();
