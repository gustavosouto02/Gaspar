<?php

namespace App\Enums;

enum ProjectStatusEnum: string
{
    case INITIATION = 'INITIATION';
    case PLANNING = 'PLANNING';
    case EXECUTION = 'EXECUTION';
    case CLOSING = 'CLOSING';
    case CLOSED = 'CLOSED';
    case SUSPENDED = 'SUSPENDED';
    case CANCELED = 'CANCELED';

    public function label(): string
    {
        return match ($this) {
            self::INITIATION => 'Iniciação',
            self::PLANNING => 'Planejamento',
            self::EXECUTION => 'Execução',
            self::CLOSING => 'Encerramento',
            self::CLOSED => 'Encerrado',
            self::SUSPENDED => 'Suspenso',
            self::CANCELED => 'Cancelado',
        };
    }

    public function filamentColor(): string
    {
        return match ($this) {
            self::INITIATION => 'gray',
            self::PLANNING => 'info',
            self::EXECUTION => 'primary',
            self::CLOSING => 'warning',
            self::CLOSED => 'success',
            self::SUSPENDED => 'warning',
            self::CANCELED => 'danger',
        };
    }

    /**
     * Situações em que o projeto já foi finalizado (encerrado ou cancelado).
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::CLOSED, self::CANCELED], true);
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
