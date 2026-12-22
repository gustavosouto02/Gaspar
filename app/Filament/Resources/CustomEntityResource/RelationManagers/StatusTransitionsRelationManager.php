<?php

namespace App\Filament\Resources\CustomEntityResource\RelationManagers;

use App\Enums\FieldTypeEnum;
use App\Enums\RuleOperatorEnum;
use App\Filament\Resources\Concerns\LocksProcessStructure;
use App\Filament\Resources\Concerns\SwitchesSystematizationMode;
use App\Models\CustomField;
use App\Models\ProcessMember;
use App\Models\ProcessRole;
use App\Models\ProcessStatus;
use App\Models\StatusTransition;
use App\Services\DemandRuleFields;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class StatusTransitionsRelationManager extends RelationManager
{
    use LocksProcessStructure;
    use SwitchesSystematizationMode;

    protected static string $relationship = 'statusTransitions';

    protected static ?string $title = 'Fluxo do Processo';

    protected static ?string $modelLabel = 'Transição';

    protected static ?string $pluralModelLabel = 'Transições';

    /**
     * Id da situação Condicional (gateway), cacheado por instância
     */
    private ?string $conditionalStatusId = null;

    private function conditionalStatusId(): ?string
    {
        return $this->conditionalStatusId ??= ProcessStatus::findBySystemKey('conditional')?->id;
    }

    private function isConditionalStatusId(?string $statusId): bool
    {
        return $statusId !== null && $statusId === $this->conditionalStatusId();
    }

    private function resolveConditionFieldType(?string $fieldId): ?FieldTypeEnum
    {
        if (! $fieldId) {
            return null;
        }

        return DemandRuleFields::isNative($fieldId)
            ? (DemandRuleFields::FIELDS[$fieldId]['type'] ?? null)
            : CustomField::find($fieldId)?->field_type;
    }

    public function form(Form $form): Form
    {
        $entity = $this->getOwnerRecord();

        // A Condicional (gateway), Cancelada e Avaliada nunca são situações de origem
        $fromStatusOptions = $entity->processStatuses()->withoutSpecialSystemStatuses()->pluck('name', 'process_statuses.id')->toArray();
        // Cancelada e Avaliada não são opções de destino manual de transição no fluxo do processo
        $toStatusOptions = $entity->processStatuses()->withoutUnmanualTransitions()->pluck('name', 'process_statuses.id')->toArray();
        $roleOptions = [
            '__requester__' => 'Quem abriu a demanda (automático)',
        ];

        // Busca todos os papéis e verifica se há usuários atrelados a eles neste processo
        $allRoles = ProcessRole::orderBy('name')->get();
        foreach ($allRoles as $role) {
            $roleMembers = ProcessMember::with('user')
                ->where('entity_id', $entity->id)
                ->where('process_role_id', $role->id)
                ->get();

            if ($roleMembers->isNotEmpty()) {
                $userNames = $roleMembers->map(fn ($m) => $m->user?->name)->filter()->unique()->implode(', ');
                $roleOptions[$role->id] = "{$role->name} ({$userNames})";
            } else {
                $roleOptions[$role->id] = "{$role->name}";
            }
        }

        // Situações elegíveis como resultado de uma regra ou do "senão":
        // as do processo, exceto Condicional, Cancelada, Avaliada e a situação de origem da transição
        $thenStatusOptions = function (?string $fromStatusId) use ($entity): array {
            return $entity->processStatuses()
                ->withoutSpecialSystemStatuses()
                ->when($fromStatusId, fn ($q) => $q->where('process_statuses.id', '!=', $fromStatusId))
                ->pluck('name', 'process_statuses.id')
                ->toArray();
        };

        // Toda demanda nasce em "Nova": é a origem sugerida
        $initialStatusId = $entity->initialProcessStatus()?->id;

        return $form->schema([
            Forms\Components\Select::make('from_status_id')
                ->label('De (situação atual)')
                ->options($fromStatusOptions)
                ->default($initialStatusId)
                ->required()
                // Cada situação de origem tem um único destino: uma só transição "Enviar"
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('entity_id', $entity->id))
                ->validationMessages(['unique' => 'Já existe uma transição saindo desta situação.'])
                ->live()
                // Se a origem passar a ser igual ao destino já escolhido, o destino é limpo
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    if ($state && $get('to_status_id') === $state) {
                        $set('to_status_id', null);
                    }
                })
                ->placeholder('Selecione a situação de origem'),

            Forms\Components\Select::make('to_status_id')
                ->label('Para (próxima situação)')
                // A própria situação de origem não é destino possível
                ->options(fn (Get $get) => array_diff_key($toStatusOptions, [$get('from_status_id') => true]))
                ->required()
                ->different('from_status_id')
                ->validationMessages(['different' => 'O destino precisa ser diferente da situação de origem.'])
                ->live(),

            Forms\Components\Select::make('allowed_role_ids')
                ->label('Papéis que podem disparar')
                ->options($roleOptions)
                ->multiple()
                ->required()
                ->placeholder('Selecione os papéis permitidos...')
                ->helperText('Selecione ao menos um papel com permissão para disparar esta transição'),

            Forms\Components\Section::make('Tabela de decisão')
                ->description('Regras avaliadas em ordem; a primeira que casar define a situação de destino. Se nenhuma casar, vale o "Senão vai para".')
                ->visible(fn (Get $get) => $this->isConditionalStatusId($get('to_status_id')))
                ->columnSpanFull()
                ->schema([
                    Forms\Components\Repeater::make('rules')
                        ->label('Regras')
                        ->relationship()
                        ->orderColumn('rule_order')
                        ->reorderable()
                        ->minItems(1)
                        ->defaultItems(0)
                        ->addActionLabel('Adicionar regra')
                        ->itemLabel(fn (array $state) => $this->summarizeRule($state))
                        ->schema([
                            Forms\Components\Repeater::make('conditions')
                                ->label('Condições (todas devem ser verdadeiras)')
                                ->minItems(1)
                                ->defaultItems(1)
                                ->addActionLabel('Adicionar condição')
                                ->columns(3)
                                ->schema($this->conditionSchema($entity))
                                ->afterStateHydrated(function (Forms\Components\Repeater $component, $state) {
                                    if (! is_array($state)) {
                                        return;
                                    }
                                    $hydrated = [];
                                    foreach ($state as $key => $item) {
                                        if (! is_array($item)) {
                                            continue;
                                        }
                                        $val = $item['value'] ?? null;
                                        $type = $this->resolveConditionFieldType($item['field_id'] ?? null);

                                        $item['value_number'] = null;
                                        $item['value_date'] = null;
                                        $item['value_choice'] = null;
                                        $item['value_text'] = null;
                                        $item['value_list'] = [];
                                        $item['value_min_number'] = null;
                                        $item['value_max_number'] = null;
                                        $item['value_min_date'] = null;
                                        $item['value_max_date'] = null;

                                        if (is_array($val) && (isset($val['min']) || isset($val['max']) || array_key_exists('min', $val))) {
                                            if ($type === FieldTypeEnum::DATE) {
                                                $item['value_min_date'] = $val['min'] ?? null;
                                                $item['value_max_date'] = $val['max'] ?? null;
                                            } else {
                                                $item['value_min_number'] = $val['min'] ?? null;
                                                $item['value_max_number'] = $val['max'] ?? null;
                                            }
                                        } elseif (is_array($val)) {
                                            $item['value_list'] = $val;
                                        } elseif ($val !== null) {
                                            match ($type) {
                                                FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY => $item['value_number'] = $val,
                                                FieldTypeEnum::DATE => $item['value_date'] = $val,
                                                FieldTypeEnum::SELECT, FieldTypeEnum::RADIO => $item['value_choice'] = $val,
                                                default => $item['value_text'] = $val,
                                            };
                                        }
                                        $hydrated[$key] = $item;
                                    }
                                    $component->state($hydrated);
                                })
                                ->mutateDehydratedStateUsing(function (?array $state): array {
                                    if (! is_array($state)) {
                                        return [];
                                    }
                                    $clean = [];
                                    foreach ($state as $key => $item) {
                                        if (! is_array($item)) {
                                            continue;
                                        }
                                        $operator = isset($item['operator']) ? RuleOperatorEnum::tryFrom($item['operator']) : null;
                                        $kind = $operator?->valueKind() ?? 'single';

                                        if ($kind === 'range') {
                                            $item['value'] = [
                                                'min' => $item['value_min_number'] ?? $item['value_min_date'] ?? null,
                                                'max' => $item['value_max_number'] ?? $item['value_max_date'] ?? null,
                                            ];
                                        } elseif ($kind === 'list') {
                                            $item['value'] = $item['value_list'] ?? [];
                                        } elseif ($kind === 'none') {
                                            $item['value'] = null;
                                        } else {
                                            $item['value'] = $item['value_number']
                                                ?? $item['value_date']
                                                ?? $item['value_choice']
                                                ?? $item['value_text']
                                                ?? null;
                                        }

                                        unset(
                                            $item['value_number'],
                                            $item['value_date'],
                                            $item['value_choice'],
                                            $item['value_text'],
                                            $item['value_list'],
                                            $item['value_min_number'],
                                            $item['value_max_number'],
                                            $item['value_min_date'],
                                            $item['value_max_date'],
                                        );
                                        $clean[$key] = $item;
                                    }

                                    return $clean;
                                }),

                            Forms\Components\Select::make('to_status_id')
                                ->label('Então vai para')
                                ->options(fn (Get $get) => $thenStatusOptions($get('../../from_status_id')))
                                ->required(),
                        ]),

                    Forms\Components\Select::make('default_to_status_id')
                        ->label('Senão vai para')
                        ->options(fn (Get $get) => $thenStatusOptions($get('from_status_id')))
                        ->required(fn (Get $get) => $this->isConditionalStatusId($get('to_status_id')))
                        ->helperText('Situação aplicada quando nenhuma regra casar'),
                ]),
        ])->columns(2);
    }

    /**
     * Campos de uma condição: campo do processo, operador válido para o tipo
     * do campo e o valor no formato exigido pelo operador
     *
     * @return array<Forms\Components\Component>
     */
    private function conditionSchema($entity): array
    {
        $fieldOptions = function () use ($entity): array {
            $groups = [
                'Campos da Demanda' => DemandRuleFields::selectOptions(),
            ];

            $customFields = $entity->fields()
                ->where('custom_fields.field_type', '!=', FieldTypeEnum::COMBO->value)
                ->pluck('custom_fields.name', 'custom_fields.id')
                ->toArray();

            if (! empty($customFields)) {
                $groups['Campos do Processo'] = $customFields;
            }

            return $groups;
        };

        $fieldType = fn (Get $get): ?FieldTypeEnum => $this->resolveConditionFieldType($get('field_id'));

        $valueKind = function (Get $get): ?string {
            $operator = $get('operator');

            return $operator ? RuleOperatorEnum::tryFrom($operator)?->valueKind() : null;
        };

        $choiceOptions = function (Get $get): array {
            $fieldId = $get('field_id');
            if (! $fieldId) {
                return [];
            }

            if (DemandRuleFields::isNative($fieldId)) {
                return DemandRuleFields::choiceOptions($fieldId);
            }

            $options = CustomField::find($fieldId)?->options_json ?? [];

            return array_combine($options, $options) ?: [];
        };

        $clearValues = function (Set $set): void {
            $set('value_number', null);
            $set('value_date', null);
            $set('value_choice', null);
            $set('value_text', null);
            $set('value_list', null);
            $set('value_min_number', null);
            $set('value_max_number', null);
            $set('value_min_date', null);
            $set('value_max_date', null);
        };

        return [
            Forms\Components\Select::make('field_id')
                ->label('Campo')
                ->options($fieldOptions)
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set) use ($clearValues) {
                    $set('operator', null);
                    $clearValues($set);
                }),

            Forms\Components\Select::make('operator')
                ->label('Operador')
                ->options(function (Get $get) use ($fieldType) {
                    $fieldId = $get('field_id');
                    if (! $fieldId) {
                        return [];
                    }

                    if (DemandRuleFields::isNative($fieldId)) {
                        return DemandRuleFields::operatorOptions($fieldId);
                    }

                    $type = $fieldType($get);

                    return $type ? RuleOperatorEnum::optionsForFieldType($type) : [];
                })
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $clearValues($set)),

            // Valor único: número / moeda
            Forms\Components\TextInput::make('value_number')
                ->label('Valor')
                ->numeric()
                ->prefix(fn (Get $get) => $fieldType($get) === FieldTypeEnum::CURRENCY ? 'R$' : null)
                ->visible(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true))
                ->required(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true)),

            // Valor único: data
            Forms\Components\DatePicker::make('value_date')
                ->label('Valor')
                ->visible(fn (Get $get) => $valueKind($get) === 'single' && $fieldType($get) === FieldTypeEnum::DATE)
                ->required(fn (Get $get) => $valueKind($get) === 'single' && $fieldType($get) === FieldTypeEnum::DATE),

            // Valor único: opção do campo (SELECT/RADIO)
            Forms\Components\Select::make('value_choice')
                ->label('Valor')
                ->options($choiceOptions)
                ->searchable()
                ->visible(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::SELECT, FieldTypeEnum::RADIO], true))
                ->required(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::SELECT, FieldTypeEnum::RADIO], true)),

            // Valor único: texto (TEXT, TEXTAREA, EMAIL)
            Forms\Components\TextInput::make('value_text')
                ->label('Valor')
                ->visible(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::TEXT, FieldTypeEnum::TEXTAREA, FieldTypeEnum::EMAIL], true))
                ->required(fn (Get $get) => $valueKind($get) === 'single' && in_array($fieldType($get), [FieldTypeEnum::TEXT, FieldTypeEnum::TEXTAREA, FieldTypeEnum::EMAIL], true)),

            // Lista de opções ("em lista")
            Forms\Components\Select::make('value_list')
                ->label('Valores')
                ->options($choiceOptions)
                ->searchable()
                ->multiple()
                ->visible(fn (Get $get) => $valueKind($get) === 'list')
                ->required(fn (Get $get) => $valueKind($get) === 'list'),

            // Intervalo "entre": número / moeda
            Forms\Components\TextInput::make('value_min_number')
                ->label('De')
                ->numeric()
                ->prefix(fn (Get $get) => $fieldType($get) === FieldTypeEnum::CURRENCY ? 'R$' : null)
                ->visible(fn (Get $get) => $valueKind($get) === 'range' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true))
                ->required(fn (Get $get) => $valueKind($get) === 'range' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true)),
            Forms\Components\TextInput::make('value_max_number')
                ->label('Até')
                ->numeric()
                ->prefix(fn (Get $get) => $fieldType($get) === FieldTypeEnum::CURRENCY ? 'R$' : null)
                ->visible(fn (Get $get) => $valueKind($get) === 'range' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true))
                ->required(fn (Get $get) => $valueKind($get) === 'range' && in_array($fieldType($get), [FieldTypeEnum::NUMBER, FieldTypeEnum::CURRENCY], true)),

            // Intervalo "entre": data
            Forms\Components\DatePicker::make('value_min_date')
                ->label('De')
                ->visible(fn (Get $get) => $valueKind($get) === 'range' && $fieldType($get) === FieldTypeEnum::DATE)
                ->required(fn (Get $get) => $valueKind($get) === 'range' && $fieldType($get) === FieldTypeEnum::DATE),
            Forms\Components\DatePicker::make('value_max_date')
                ->label('Até')
                ->visible(fn (Get $get) => $valueKind($get) === 'range' && $fieldType($get) === FieldTypeEnum::DATE)
                ->required(fn (Get $get) => $valueKind($get) === 'range' && $fieldType($get) === FieldTypeEnum::DATE),
        ];
    }

    /**
     * Resumo da regra para o cabeçalho do item: "Se Valor > 1000 → Em aprovação"
     */
    private function summarizeRule(array $state): string
    {
        try {
            $conditions = array_values($state['conditions'] ?? []);
            $first = $conditions[0] ?? null;

            if (! $first || empty($first['field_id']) || empty($first['operator'])) {
                return 'Nova regra';
            }

            $fieldId = $first['field_id'];
            $fieldName = DemandRuleFields::isNative($fieldId)
                ? (DemandRuleFields::FIELDS[$fieldId]['label'] ?? '?')
                : (CustomField::find($fieldId)?->name ?? '?');
            $operator = RuleOperatorEnum::tryFrom($first['operator']);
            $rawValue = $first['value']
                ?? $first['value_number']
                ?? $first['value_date']
                ?? $first['value_choice']
                ?? $first['value_text']
                ?? null;

            $min = $first['value_min_number'] ?? $first['value_min_date'] ?? null;
            $max = $first['value_max_number'] ?? $first['value_max_date'] ?? null;

            if ($rawValue === null && ($min !== null || $max !== null)) {
                $value = sprintf('%s e %s', $min ?? '?', $max ?? '?');
            } elseif ($rawValue === null && ! empty($first['value_list'])) {
                $value = DemandRuleFields::formatValue($fieldId, $first['value_list']);
            } elseif (is_array($rawValue)) {
                $value = isset($rawValue['min']) || isset($rawValue['max'])
                    ? sprintf('%s e %s', $rawValue['min'] ?? '?', $rawValue['max'] ?? '?')
                    : DemandRuleFields::formatValue($fieldId, $rawValue);
            } else {
                $value = $rawValue !== null ? DemandRuleFields::formatValue($fieldId, $rawValue) : null;
            }

            $summary = trim(sprintf('Se %s %s %s', $fieldName, $operator?->symbol() ?? '?', $value ?? ''));

            if (count($conditions) > 1) {
                $summary .= sprintf(' (+%d condições)', count($conditions) - 1);
            }

            $statusName = ! empty($state['to_status_id'])
                ? ProcessStatus::find($state['to_status_id'])?->name
                : null;

            return $statusName ? "{$summary} → {$statusName}" : $summary;
        } catch (\Throwable $t) {
            return 'Regra';
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(fn () => $this->structureLockedNotice())
            ->recordTitle(fn (StatusTransition $record): string => "{$record->fromStatus?->name} → {$record->toStatus?->name}")
            ->modifyQueryUsing(fn ($query) => $query->with(['fromStatus', 'toStatus', 'defaultToStatus', 'rules.toStatus']))
            ->columns([
                Tables\Columns\TextColumn::make('fromStatus.name')
                    ->label('De')
                    ->placeholder('Qualquer situação')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('toStatus.name')
                    ->label('Para')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(function ($state, StatusTransition $record) {
                        if (! $record->toStatus?->isConditional()) {
                            return $state;
                        }

                        $targets = $record->rules
                            ->map(fn ($rule) => $rule->toStatus?->name)
                            ->push($record->defaultToStatus?->name)
                            ->filter()
                            ->unique()
                            ->implode(' | ');

                        return $targets !== '' ? "Condicional → {$targets}" : 'Condicional';
                    }),

                Tables\Columns\TextColumn::make('allowed_role_ids')
                    ->label('Papéis permitidos')
                    ->getStateUsing(function (StatusTransition $record) {
                        $ids = $record->allowed_role_ids;

                        if (empty($ids) || ! is_array($ids)) {
                            return 'Todos os membros';
                        }

                        $labels = collect();

                        if (in_array('__requester__', $ids)) {
                            $labels->push('Quem abriu a demanda');
                        }
                        if (in_array('__assignee__', $ids)) {
                            $labels->push('Responsável (Atual)');
                        }

                        $staticRolesIds = array_diff($ids, ['__requester__', '__assignee__']);
                        if (! empty($staticRolesIds)) {
                            static $cachedRoles = null;
                            static $cachedMembersByEntity = [];

                            if ($cachedRoles === null) {
                                $cachedRoles = ProcessRole::all()->keyBy('id');
                            }

                            if (! isset($cachedMembersByEntity[$record->entity_id])) {
                                $cachedMembersByEntity[$record->entity_id] = ProcessMember::with('user')
                                    ->where('entity_id', $record->entity_id)
                                    ->get()
                                    ->groupBy('process_role_id');
                            }

                            $membersByRole = $cachedMembersByEntity[$record->entity_id];

                            foreach ($staticRolesIds as $roleId) {
                                $role = $cachedRoles->get($roleId);
                                if (! $role) {
                                    continue;
                                }

                                $members = $membersByRole->get($roleId, collect());

                                if ($members->isEmpty()) {
                                    $labels->push("{$role->name} (Sem usuários)");
                                } else {
                                    $names = $members->map(fn ($m) => $m->user?->name)->filter()->unique()->implode(', ');
                                    $labels->push("{$role->name} ({$names})");
                                }
                            }
                        }

                        return $labels->isEmpty() ? 'Todos os membros' : $labels->implode(' / ');
                    })
                    ->wrap(),
            ])
            ->defaultSort('display_order')
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Adicionar Transição')
                    ->modalHeading('Adicionar Transição')
                    ->modalSubmitActionLabel('Adicionar')
                    ->color('primary')
                    ->modalWidth('5xl')
                    ->after(fn (StatusTransition $record) => $this->cleanupDecisionTable($record)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()
                    ->modalWidth('5xl')
                    ->after(fn (StatusTransition $record) => $this->cleanupDecisionTable($record)),
                Tables\Actions\DeleteAction::make(),
            ])
            ->reorderable('display_order', fn (): bool => ! $this->isReadOnly())
            ->bulkActions([]);
    }

    /**
     * Se o destino deixou de ser a Condicional, remove regras e "senão" dormentes
     */
    private function cleanupDecisionTable(StatusTransition $record): void
    {
        if ($record->toStatus?->isConditional()) {
            return;
        }

        $record->rules()->delete();

        if ($record->default_to_status_id !== null) {
            $record->update(['default_to_status_id' => null]);
        }
    }
}
