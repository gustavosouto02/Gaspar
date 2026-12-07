<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Dispensa o cron: o primeiro acesso do dia, a partir do horário configurado, envia os
 * alertas de prazo depois que a resposta já foi entregue ao navegador.
 */
class RunDailyDeadlineCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('gaspar.deadlines.run_on_request') || ! file_exists(storage_path('app/installed.txt'))) {
            return;
        }

        try {
            $now = now(config('gaspar.deadlines.timezone'));

            if ($now->hour < config('gaspar.deadlines.hour')) {
                return;
            }

            // add() só grava se a chave não existir: apenas um acesso por dia passa daqui
            if (! Cache::add('deadline-check:'.$now->toDateString(), true, $now->copy()->addDay())) {
                return;
            }

            @ignore_user_abort(true);
            @set_time_limit(300);

            Artisan::call('app:check-demand-deadlines');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
