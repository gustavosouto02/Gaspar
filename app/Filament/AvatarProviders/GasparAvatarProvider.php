<?php

namespace App\Filament\AvatarProviders;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar padrão do GASPAR: iniciais em SVG embutido (data URI), sem depender do ui-avatars.com.
 * Fundo zinco #3F3F46 com texto branco (10,4:1): neutro na barra marinho (tema claro) e na zinco (tema escuro).
 */
class GasparAvatarProvider implements AvatarProvider
{
    public function get(Model | Authenticatable $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->filter()
            ->map(fn (string $segment): string => mb_strtoupper(mb_substr($segment, 0, 1)))
            ->take(2)
            ->join('');

        $initials = htmlspecialchars($initials, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#3F3F46"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" fill="#FFFFFF" '
            .'font-family="Inter, ui-sans-serif, system-ui, sans-serif" font-size="26" font-weight="600">'
            .$initials.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
