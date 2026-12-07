<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cron é opcional (ver RunDailyDeadlineCheck); com ele os alertas saem mesmo sem acessos
Schedule::command('app:check-demand-deadlines')
    ->dailyAt(sprintf('%02d:00', config('gaspar.deadlines.hour')))
    ->timezone(config('gaspar.deadlines.timezone'));
