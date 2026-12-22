<?php

namespace App\Enums;

enum FieldTypeEnum: string
{
    case TEXT = 'TEXT';
    case TEXTAREA = 'TEXTAREA';
    case NUMBER = 'NUMBER';
    case CURRENCY = 'CURRENCY';
    case DATE = 'DATE';
    case SELECT = 'SELECT';
    case CHECKBOX = 'CHECKBOX';
    case RADIO = 'RADIO';
    case EMAIL = 'EMAIL';
    case COMBO = 'COMBO';

    public static function options(): array
    {
        return [
            self::TEXT->value => 'Texto Simples',
            self::TEXTAREA->value => 'Área de Texto',
            self::NUMBER->value => 'Número',
            self::CURRENCY->value => 'Moeda (R$)',
            self::DATE->value => 'Data',
            self::SELECT->value => 'Caixa de Seleção',
            self::CHECKBOX->value => 'Checkbox',
            self::RADIO->value => 'Botão de Rádio',
            self::EMAIL->value => 'E-mail',
            self::COMBO->value => 'Combo (vínculo com cadastro)',
        ];
    }

    /** Rótulo curto em português para as etiquetas de tipo nas tabelas */
    public static function badgeLabel(self|string|null $type): string
    {
        $value = $type instanceof self ? $type->value : $type;

        return match ($value) {
            self::TEXT->value => 'Texto',
            self::TEXTAREA->value => 'Texto longo',
            self::NUMBER->value => 'Número',
            self::CURRENCY->value => 'Moeda',
            self::DATE->value => 'Data',
            self::SELECT->value => 'Seleção',
            self::CHECKBOX->value => 'Caixa de marcação',
            self::RADIO->value => 'Opções',
            self::EMAIL->value => 'E-mail',
            self::COMBO->value => 'Vínculo',
            default => (string) $value,
        };
    }
}
