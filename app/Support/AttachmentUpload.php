<?php

namespace App\Support;

use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Campo de anexos padrão do sistema: lista fechada de tipos (sem SVG/HTML/scripts/zip,
 * que seriam servidos do mesmo domínio), limites de tamanho e quantidade, pré-visualização,
 * abertura e download, mantendo o nome original do arquivo.
 */
class AttachmentUpload
{
    public const MIME_TYPES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'application/pdf',
        'text/plain', 'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/vnd.oasis.opendocument.presentation',
    ];

    public static function make(string $name, string $directory): FileUpload
    {
        return FileUpload::make($name)
            ->label('Anexos:')
            ->multiple()
            ->directory($directory)
            ->acceptedFileTypes(self::MIME_TYPES)
            ->maxSize(10240)
            ->maxFiles(10)
            ->helperText('Imagens (JPG, PNG, WEBP, GIF), PDF, Word, Excel, PowerPoint, LibreOffice, TXT e CSV. Até 10 MB por arquivo, 10 arquivos.')
            ->previewable()
            ->openable()
            ->downloadable()
            ->getUploadedFileNameForStorageUsing(
                fn (TemporaryUploadedFile $file): string => self::storageName($file->getClientOriginalName(), $directory)
            );
    }

    /** Nome original (higienizado); se já existir na pasta, acrescenta "-2", "-3"... para não sobrescrever */
    public static function storageName(string $original, string $directory): string
    {
        $extension = Str::lower(pathinfo($original, PATHINFO_EXTENSION));
        $base = trim(preg_replace('/[^\pL\pN._() -]+/u', '_', pathinfo($original, PATHINFO_FILENAME)), ' ._') ?: 'arquivo';
        $base = Str::limit($base, 120, '');
        $suffix = $extension !== '' ? ".{$extension}" : '';

        $disk = Storage::disk('public');
        $name = $base.$suffix;

        for ($i = 2; $disk->exists("{$directory}/{$name}"); $i++) {
            $name = "{$base}-{$i}{$suffix}";
        }

        return $name;
    }
}
