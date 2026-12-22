<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomRecordResource\Pages;
use App\Filament\Resources\CustomRecordResource\RelationManagers;
use App\Models\CustomRecord;
use App\Services\CustomFieldComponentFactory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CustomRecordResource extends Resource
{
    protected static ?string $model = CustomRecord::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function getTypeId(): ?string
    {
        if ($typeId = request()->query('type_id')) {
            return $typeId;
        }

        if (request()->header('referer')) {
            parse_str(parse_url(request()->header('referer'), PHP_URL_QUERY) ?? '', $query);
            if (isset($query['type_id'])) {
                return $query['type_id'];
            }
        }

        return null;
    }

    public static function getModelLabel(): string
    {
        if ($typeId = static::getTypeId()) {
            $type = \App\Models\CustomRecordType::find($typeId);
            if ($type) {
                return $type->name; // Poderia usar Str::singular($type->name)
            }
        }
        return 'Registro';
    }

    public static function getPluralModelLabel(): string
    {
        if ($typeId = static::getTypeId()) {
            $type = \App\Models\CustomRecordType::find($typeId);
            if ($type) {
                return $type->name;
            }
        }
        return 'Registros';
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        try {
            $types = \App\Models\CustomRecordType::where('is_active', true)->where('is_system', false)->get();
            foreach ($types as $type) {
                $items[] = \Filament\Navigation\NavigationItem::make($type->name)
                    ->group('Cadastros')
                    ->icon('heroicon-o-document-text')
                    ->url(static::getUrl('index', ['type_id' => $type->id]))
                    ->isActiveWhen(fn () => request()->query('type_id') == $type->id);
            }
        } catch (\Exception $e) {
            // Ignora erro caso a tabela não exista ainda (durante migrations)
        }
        return $items;
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = parent::getEloquentQuery();
        if ($typeId = static::getTypeId()) {
            $query->where('custom_record_type_id', $typeId);
        }
        return $query;
    }

    public static function form(Form $form): Form
    {
        $livewire = $form->getLivewire();
        $typeId = property_exists($livewire, 'type_id') ? $livewire->type_id : static::getTypeId();
        
        if (! $typeId && $form->getRecord()) {
            $typeId = $form->getRecord()->custom_record_type_id;
        }

        $schema = [
            Forms\Components\Placeholder::make('code_placeholder')
                ->label('Número:')
                ->content(fn ($record) => $record?->code ?? 'NOVO'),
            Forms\Components\Placeholder::make('created_by_placeholder')
                ->label('Criado por:')
                ->content(fn ($record) => $record?->creatorName() ?? 'Sistema')
                ->visible(fn ($record) => $record !== null),
        ];

        if ($typeId) {
            $type = \App\Models\CustomRecordType::with('fields')->find($typeId);
            if ($type) {
                $fieldFactory = app(CustomFieldComponentFactory::class);

                foreach ($type->fields as $field) {
                    $component = $fieldFactory->make($field, "data_json.{$field->key}")
                        ->required($field->is_required);

                    $schema[] = $component;
                }
            }
        }

        return $form->schema($schema);
    }

    public static function table(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $typeId = property_exists($livewire, 'type_id') ? $livewire->type_id : static::getTypeId();
        
        $columns = [
            Tables\Columns\TextColumn::make('code')
                ->label('Número')
                ->searchable()
                ->sortable(),
        ];

        if ($typeId) {
            $type = \App\Models\CustomRecordType::with('fields')->find($typeId);
            if ($type) {
                $visibleFields = $type->fields->reject(
                    fn ($field) => app(\App\Services\MoneyFieldVisibility::class)->isHiddenFor(auth()->user(), $field, $type)
                );

                foreach ($visibleFields->take(4) as $field) {
                    $isLookup = $field->field_type === \App\Enums\FieldTypeEnum::COMBO;

                    // O valor de um vínculo é um UUID: buscar/ordenar por ele não faz sentido
                    $column = Tables\Columns\TextColumn::make("data_json.{$field->key}")
                        ->label($field->name)
                        ->searchable(! $isLookup)
                        ->sortable(! $isLookup);

                    if ($isLookup || $field->field_type === \App\Enums\FieldTypeEnum::CURRENCY) {
                        $column->formatStateUsing(fn ($state) => app(\App\Services\CustomFieldValueFormatter::class)->format($field, $state));
                    }

                    $columns[] = $column;
                }
            }
        }

        $columns[] = Tables\Columns\TextColumn::make('creator.name')
            ->label('Criado por')
            ->placeholder('Sistema')
            ->searchable()
            ->sortable();

        $columns[] = Tables\Columns\TextColumn::make('created_at')
            ->label('Criado em')
            ->dateTime('d/m/Y H:i')
            ->sortable()
            ->toggleable(isToggledHiddenByDefault: true);

        return $table
            ->columns($columns)
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->url(fn (\App\Models\CustomRecord $record) => static::getUrl('view', ['record' => $record, 'type_id' => $record->custom_record_type_id])),
                Tables\Actions\EditAction::make()
                    ->url(fn (\App\Models\CustomRecord $record) => static::getUrl('edit', ['record' => $record, 'type_id' => $record->custom_record_type_id])),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->recordUrl(fn (\App\Models\CustomRecord $record) => static::getUrl('view', ['record' => $record, 'type_id' => $record->custom_record_type_id]));
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomRecords::route('/'),
            'create' => Pages\CreateCustomRecord::route('/create'),
            'view' => Pages\ViewCustomRecord::route('/{record}'),
            'edit' => Pages\EditCustomRecord::route('/{record}/edit'),
        ];
    }

    public static function getUrl(string $name = 'index', array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?\Illuminate\Database\Eloquent\Model $tenant = null): string
    {
        if (! isset($parameters['type_id']) && ($typeId = static::getTypeId())) {
            $parameters['type_id'] = $typeId;
        }

        return parent::getUrl($name, $parameters, $isAbsolute, $panel, $tenant);
    }
}
