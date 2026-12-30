<?php

namespace App\Filament\Pages;

use App\Filament\Pages\MailConfiguration;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Mostra o manual (LEIAME.html) e o guia do cPanel (HOSTGATOR.html) dentro do painel, em
 * /admin/leiame. Os arquivos ficam na pasta privada da instalação, fora de `public`.
 */
class Leiame extends Page
{
    protected static ?string $slug = 'leiame';

    protected static ?string $navigationIcon = 'heroicon-o-cog-8-tooth';

    protected static ?string $navigationGroup = 'Administração';

    protected static ?string $navigationLabel = 'Sistema';

    protected static ?string $title = 'Manual';

    protected static string $view = 'filament.pages.leiame';

    #[Url]
    public string $documento = 'leiame';

    /**
     * Uma única entrada no menu para Manual, Configuração de E-mail e Atualizações. As três telas
     * mostram as mesmas abas e mantêm os próprios endereços.
     */
    public static function getNavigationItems(): array
    {
        $rotas = array_map(
            fn (string $pagina) => $pagina::getRouteName(),
            [static::class, MailConfiguration::class, Updates::class],
        );

        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->isActiveWhen(fn (): bool => request()->routeIs(...$rotas))
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl()),
        ];
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! in_array($this->documento, ['leiame', 'hostgator'], true)) {
            $this->documento = 'leiame';
        }
    }

    /**
     * HTML do documento escolhido, ou null se o arquivo não vier no pacote. Os links entre os
     * dois documentos passam a abrir pela própria página.
     */
    public function conteudo(): ?string
    {
        $arquivo = base_path($this->documento === 'hostgator' ? 'HOSTGATOR.html' : 'LEIAME.html');
        $html = is_file($arquivo) ? file_get_contents($arquivo) : false;

        if ($html === false) {
            return null;
        }

        return str_replace(
            ['href="HOSTGATOR.html"', 'href="LEIAME.html"'],
            ['href="'.e(url('admin/leiame')).'?documento=hostgator" target="_top"', 'href="'.e(url('admin/leiame')).'" target="_top"'],
            $html
        );
    }
}
