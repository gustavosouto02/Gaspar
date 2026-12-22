<?php

namespace App\Filament\Resources;

use App\Enums\ProjectStatusEnum;
use App\Enums\SatisfactionRatingEnum;
use App\Filament\Resources\Concerns\CustomFieldsRelationManager;
use App\Filament\Resources\Concerns\HasManagerField;
use App\Filament\Resources\Concerns\HasRecordTypeLabel;
use App\Filament\Resources\ProjectResource\Pages;
use App\Models\Project;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectResource extends Resource
{
    use HasManagerField, HasRecordTypeLabel;

    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationLabel = 'Projetos';

    protected static ?string $modelLabel = 'Projeto';

    protected static ?string $pluralModelLabel = 'Projetos';

    protected static ?string $navigationGroup = 'Cadastros';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make()
                    ->schema([
                        Forms\Components\Grid::make(3)
                            ->schema([
                                Forms\Components\Group::make()
                                    ->schema([
                                        Forms\Components\Placeholder::make('id_label')
                                            ->label('Número:')
                                            ->content(fn ($record) => $record ? ($record->number ?? '#'.strtoupper(substr($record->id, 0, 8))) : 'NOVO'),

                                        Forms\Components\Placeholder::make('created_at_label')
                                            ->label('Data de criação:')
                                            ->content(fn ($record) => $record ? $record->created_at->format('d/m/Y') : '-'),

                                        Forms\Components\Placeholder::make('created_by_placeholder')
                                            ->label('Criado por:')
                                            ->content(fn ($record) => $record?->creatorName() ?? 'Sistema')
                                            ->visible(fn ($record) => $record !== null),

                                        Forms\Components\Select::make('status')
                                            ->label('Situação:')
                                            ->options(ProjectStatusEnum::options())
                                            ->default(ProjectStatusEnum::INITIATION->value)
                                            ->native(false)
                                            ->required(),

                                        Forms\Components\Select::make('client_id')
                                            ->label('Cliente:')
                                            ->relationship('client', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->required(),
                                    ]),

                                Forms\Components\Group::make()
                                    ->schema([
                                        Forms\Components\Placeholder::make('start_date_forecast_label')
                                            ->label('Previsão de início:')
                                            ->content(fn ($record) => $record && $record->start_date_forecast ? $record->start_date_forecast->format('d/m/Y') : '-'),

                                        Forms\Components\Placeholder::make('end_date_forecast_label')
                                            ->label('Previsão de conclusão:')
                                            ->content(fn ($record) => $record && $record->end_date_forecast ? $record->end_date_forecast->format('d/m/Y') : '-'),

                                        Forms\Components\Placeholder::make('updated_at_label')
                                            ->label('Última atualização:')
                                            ->content(fn ($record) => $record ? $record->updated_at->format('d/m/Y') : '-'),
                                    ]),

                                Forms\Components\Group::make()
                                    ->schema([
                                        Forms\Components\Placeholder::make('end_date_label')
                                            ->label('Data de conclusão:')
                                            ->content(fn ($record) => $record && $record->end_date ? $record->end_date->format('d/m/Y') : '-'),

                                        Forms\Components\Placeholder::make('sponsor_evaluation_label')
                                            ->label('Avaliação do Sponsor:')
                                            ->content(fn ($record) => $record && $record->sponsor_rating ? $record->sponsor_rating->label() : '-'),
                                    ]),
                            ]),

                        Forms\Components\TextInput::make('acronym')
                            ->label('Sigla do projeto:')
                            ->required()
                            ->maxLength(20)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('name')
                            ->label('Nome do projeto:')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Equipe e Contatos')
                    ->schema([
                        Forms\Components\Select::make('contact_name')
                            ->label('Contato')
                            ->options(User::pluck('name', 'name'))
                            ->searchable()
                            ->required(),
                        static::managersSelect(required: true),
                        Forms\Components\Select::make('sponsor_name')
                            ->label('Sponsor')
                            ->options(User::pluck('name', 'name'))
                            ->searchable()
                            ->required(),
                        Forms\Components\Select::make('scrum_master_name')
                            ->label('Scrum Master')
                            ->options(User::pluck('name', 'name'))
                            ->searchable()
                            ->required(),
                        Forms\Components\Select::make('product_owner_name')
                            ->label('Product Owner')
                            ->options(User::pluck('name', 'name'))
                            ->searchable()
                            ->required(),
                    ])->columns(2),

                Forms\Components\Section::make('Financeiro e Avaliação')
                    ->schema([
                        Forms\Components\TextInput::make('budget')
                            ->label('Orçamento (R$)')
                            ->numeric()
                            ->required()
                            ->prefix('R$'),
                        Forms\Components\TextInput::make('spent')
                            ->label('Despendido (R$)')
                            ->numeric()
                            ->prefix('R$'),
                        Forms\Components\Select::make('sponsor_rating')
                            ->label('Avaliação do Sponsor')
                            ->options(SatisfactionRatingEnum::options()),
                        Forms\Components\Textarea::make('sponsor_comment')
                            ->label('Comentário da avaliação')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(3),

                Forms\Components\Section::make('Detalhes')
                    ->schema([
                        Forms\Components\Textarea::make('description')
                            ->label('Descrição:')
                            ->required()
                            ->columnSpanFull(),
                        Forms\Components\FileUpload::make('attachments')
                            ->label('Anexos:')
                            ->multiple()
                            ->preserveFilenames()
                            ->downloadable()
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Ativo')
                            ->default(true),
                    ]),

                Forms\Components\Section::make('Demandas')
                    ->headerActions([
                        Forms\Components\Actions\Action::make('registrar_demanda')
                            ->label('Registrar Demanda')
                            ->icon('heroicon-m-plus')
                            ->color('warning')
                            ->url(fn ($record) => $record ? DemandResource::getUrl('create', ['project_id' => $record->id]) : null),
                    ])
                    ->schema([
                        Forms\Components\ViewField::make('project_demands')
                            ->view('filament.forms.components.project-demands')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => $record !== null)
                    ->collapsible(),

                Forms\Components\Section::make('Comentários:')
                    ->schema([
                        Forms\Components\ViewField::make('treatments_timeline')
                            ->view('filament.forms.components.comments-timeline')
                            ->visible(fn ($record) => $record !== null)
                            ->columnSpanFull(),
                    ])
                    ->visible(fn ($record) => $record !== null)
                    ->collapsible(),

                ...array_filter([Project::buildCustomFieldComponents()]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->label('Número')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nome do projeto')
                    ->formatStateUsing(fn ($record) => $record->display_name)
                    ->searchable(query: fn ($query, string $search) => $query->where(
                        fn ($q) => $q->where('name', 'like', "%{$search}%")
                            ->orWhere('acronym', 'like', "%{$search}%")
                            ->orWhere('number', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhere('custom_data', 'like', "%{$search}%")
                    )),
                Tables\Columns\TextColumn::make('managers.name')
                    ->label('Gestores')
                    ->badge()
                    ->placeholder('Sem gestor'),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Cliente')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof ProjectStatusEnum ? $state->label() : $state)
                    ->color(fn ($state) => $state instanceof ProjectStatusEnum ? $state->filamentColor() : 'gray')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Ativo')
                    ->boolean(),
                Tables\Columns\TextColumn::make('creator.name')
                    ->label('Criado por')
                    ->placeholder('Sistema')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Situação')
                    ->options(ProjectStatusEnum::options()),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->recordUrl(fn (Project $record): string => Pages\ViewProject::getUrl(['record' => $record]));
    }

    public static function getRelations(): array
    {
        return [
            CustomFieldsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProject::route('/{record}'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
