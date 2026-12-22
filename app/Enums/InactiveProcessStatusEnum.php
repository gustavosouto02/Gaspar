<?php

namespace App\Enums;

enum InactiveProcessStatusEnum: string
{
    case WITH_PENDING = 'WITH_PENDING';
    case WITHOUT_PENDING = 'WITHOUT_PENDING';

    public function label(): string
    {
        return match ($this) {
            self::WITH_PENDING => 'Com pendências',
            self::WITHOUT_PENDING => 'Sem pendências',
        };
    }

    public function labelWithCount(int $pendingCount): string
    {
        if ($this === self::WITH_PENDING && $pendingCount > 0) {
            return "{$this->label()} ({$pendingCount})";
        }

        return $this->label();
    }

    public function filamentColor(): string
    {
        return match ($this) {
            self::WITH_PENDING => 'warning',
            self::WITHOUT_PENDING => 'success',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
