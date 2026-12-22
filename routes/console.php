<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 8h de Brasília (o app usa UTC)
Schedule::command('app:check-demand-deadlines')
    ->dailyAt('08:00')
    ->timezone('America/Sao_Paulo');
