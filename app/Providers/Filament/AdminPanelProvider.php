<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\GasparAvatarProvider;
use App\Filament\Pages\MyDemands;
use App\Http\Middleware\RequirePasswordChange;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->favicon(asset('favicon.svg'))
            ->homeUrl(fn (): string => MyDemands::getUrl())
            ->brandName('GASPAR')
            // Duas versões do logo (texto branco/escuro); o CSS escolhe conforme o fundo. Ver public/css/gaspar.css
            ->brandLogo(fn (): View => view('filament.brand.logo'))
            ->brandLogoHeight('2rem')
            // Avatar gerado localmente (SVG), neutro nos dois temas e sem chamada ao ui-avatars.com
            ->defaultAvatarProvider(GasparAvatarProvider::class)
            ->colors([
                // Laranja GASPAR: 400 = #E9A23B (cor da marca). O 600 (#A3600F) é o tom que o Filament usa
                // em textos e links no tema claro: 4,96:1 sobre branco. Botões primários usam sempre o 400,
                // com texto #18181B (8,2:1), via public/css/gaspar.css.
                'primary' => [
                    50 => '254, 248, 236',
                    100 => '252, 237, 207',
                    200 => '248, 217, 157',
                    300 => '242, 193, 106',
                    400 => '233, 162, 59',
                    500 => '212, 134, 31',
                    600 => '163, 96, 15',
                    700 => '142, 82, 17',
                    800 => '114, 66, 19',
                    900 => '94, 55, 19',
                    950 => '53, 28, 6',
                ],
                'gray' => Color::Zinc,
                // Situação Condicional (ProcessStatus::badgeColor)
                'purple' => Color::Purple,
            ])
            ->navigationGroups([
                NavigationGroup::make('Administração')
                    ->collapsed(),
                NavigationGroup::make('Cadastros'),
                NavigationGroup::make('Relatórios')
                    ->collapsed(),
            ])
            // Ícones e CSS dos cards post-it, depois do CSS do Filament
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): View => view('filament.hooks.gaspar-theme'),
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): View => view('filament.hooks.header-actions'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): View => view('filament.hooks.required-message'),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            // widgets são registrados por discoverWidgets; a página que exibe cada um é definida em getWidgets() de MyDemands / ControlPanel
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RequirePasswordChange::class,
            ]);
    }
}
