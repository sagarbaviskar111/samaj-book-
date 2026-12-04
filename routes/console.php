<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Search module: expire unanswered interests daily.
Schedule::command('interests:expire')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
