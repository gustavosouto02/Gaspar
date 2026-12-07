<?php

return [

    'deadlines' => [
        // Horário local dos alertas de prazo (o app grava datas em UTC)
        'timezone' => env('DEADLINE_ALERT_TIMEZONE', 'America/Sao_Paulo'),
        'hour' => (int) env('DEADLINE_ALERT_HOUR', 8),

        // Dispara os alertas pelo uso do sistema, sem depender de cron
        'run_on_request' => (bool) env('DEADLINE_RUN_ON_REQUEST', true),
    ],

];
