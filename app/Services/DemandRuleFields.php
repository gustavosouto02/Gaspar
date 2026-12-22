<?php

namespace App\Services;

use App\Enums\DemandPriorityEnum;
use App\Enums\FieldTypeEnum;
use App\Enums\RuleOperatorEnum;
use App\Models\Client;
use App\Models\Demand;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;

class DemandRuleFields
{
    public const FIELDS = [
        'demand:title' => ['label' => 'Título', 'type' => FieldTypeEnum::TEXT],
        'demand:description' => ['label' => 'Descrição', 'type' => FieldTypeEnum::TEXTAREA],
        'demand:client_id' => ['label' => 'Cliente', 'type' => FieldTypeEnum::SELECT],
        'demand:project_id' => ['label' => 'Projeto', 'type' => FieldTypeEnum::SELECT],
        'demand:supplier_id' => ['label' => 'Fornecedor', 'type' => FieldTypeEnum::SELECT],
        'demand:requested_by' => ['label' => 'Demandante', 'type' => FieldTypeEnum::SELECT],
        'demand:assigned_to' => ['label' => 'Responsável', 'type' => FieldTypeEnum::SELECT],
        'demand:priority' => ['label' => 'Prioridade', 'type' => FieldTypeEnum::SELECT],
        'demand:sla_due_at' => ['label' => 'Prazo de atendimento', 'type' => FieldTypeEnum::DATE],
        'demand:created_at' => ['label' => 'Data de criação', 'type' => FieldTypeEnum::DATE],
        'demand:attachments' => ['label' => 'Anexos', 'type' => null],
    ];

    public static function isNative(?string $fieldId): bool
    {
        return is_string($fieldId) && str_starts_with($fieldId, 'demand:');
    }

    public static function selectOptions(): array
    {
        return array_map(fn (array $meta) => $meta['label'], self::FIELDS);
    }

    public static function operatorOptions(?string $fieldId): array
    {
        if (! isset(self::FIELDS[$fieldId])) {
            return [];
        }

        return ($type = self::FIELDS[$fieldId]['type'])
            ? RuleOperatorEnum::optionsForFieldType($type)
            : [
                RuleOperatorEnum::IS_EMPTY->value => RuleOperatorEnum::IS_EMPTY->label(),
                RuleOperatorEnum::IS_FILLED->value => RuleOperatorEnum::IS_FILLED->label(),
            ];
    }

    public static function choiceOptions(?string $fieldId): array
    {
        return match ($fieldId) {
            'demand:client_id' => Client::orderBy('name')->pluck('name', 'id')->all(),
            'demand:project_id' => Project::orderBy('acronym')->orderBy('name')->get()->pluck('display_name', 'id')->all(),
            'demand:supplier_id' => Supplier::orderBy('name')->pluck('name', 'id')->all(),
            'demand:requested_by', 'demand:assigned_to' => User::orderBy('name')->pluck('name', 'id')->all(),
            'demand:priority' => DemandPriorityEnum::options(),
            default => [],
        };
    }

    public static function formatValue(string $fieldId, mixed $value): mixed
    {
        if ((self::FIELDS[$fieldId]['type'] ?? null) !== FieldTypeEnum::SELECT) {
            return is_array($value) ? implode(', ', $value) : $value;
        }

        $options = self::choiceOptions($fieldId);

        return is_array($value)
            ? implode(', ', array_map(fn ($v) => $options[(string) $v] ?? (string) $v, $value))
            : ($options[(string) $value] ?? (string) $value);
    }

    public static function extractValue(string $fieldId, Demand $demand): ?string
    {
        return match ($fieldId) {
            'demand:priority' => $demand->priority?->value,
            'demand:sla_due_at' => $demand->deadline?->toDateString(),
            'demand:created_at' => $demand->created_at?->toDateString(),
            'demand:attachments' => empty($demand->attachments) ? null : '1',
            default => isset(self::FIELDS[$fieldId]) ? $demand->{substr($fieldId, 7)} : null,
        };
    }
}
