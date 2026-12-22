<?php

namespace App\Http\Middleware;

use App\Filament\Pages\SetPassword;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    /**
     * Quem entrou com senha provisória só consegue definir a própria senha (ou sair).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Filament::auth()->user();

        if (! $user?->must_change_password
            || $request->routeIs(SetPassword::getRouteName(), 'filament.admin.auth.logout')) {
            return $next($request);
        }

        return redirect()->to(SetPassword::getUrl());
    }
}
