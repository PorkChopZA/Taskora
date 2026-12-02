<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Completed support tickets are kept for 12 months (ADR-31). Needs `php artisan schedule:run` every minute.
Schedule::command('support:prune')->daily()->at('03:15')->withoutOverlapping();
