<?php

use Illuminate\Support\Facades\Schedule;

// Runs hourly and catches up: a bill is created on the first run on or after
// its (month-end clamped) day. Needs `php artisan schedule:work` running.
Schedule::command('expenses:generate-recurring')
    ->hourly()
    ->timezone('Asia/Kuala_Lumpur')
    ->withoutOverlapping()
    ->onOneServer();
