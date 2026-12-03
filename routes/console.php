<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Completed support tickets are kept for 12 months (ADR-31). Needs `php artisan schedule:run` every minute.
Schedule::command('support:prune')->daily()->at('03:15')->withoutOverlapping();

// Subscription grace periods, read-only plans and cancelled plans (ADR-33). Needs `php artisan schedule:run` every
// minute (KN-20).
Schedule::command('i2wt:billing')->daily()->at('02:30')->withoutOverlapping();
