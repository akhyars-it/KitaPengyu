<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs hourly and catches up: a bill is created on the first run on or after
// its (month-end clamped) day. Needs `php artisan schedule:work` running.
Schedule::command('expenses:generate-recurring')
    ->hourly()
    ->timezone('Asia/Kuala_Lumpur')
    ->withoutOverlapping()
    ->onOneServer();
