<?php

namespace App\Filament\Resources;

use App\Enums\UserRoleEnum;
use App\Filament\Resources\Concerns\CustomFieldsRelationManager;
use App\Filament\Resources\Concerns\HasRecordTypeLabel;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Support\InitialAccess;
use App\Support\PhoneInput;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

class UserResource extends Resource
{
    use HasRecordTypeLabel;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Usuários';

    protected static ?string $modelLabel = 'Usuário';

    protected static ?string $pluralModelLabel = 'Usuários';

    protected static ?string $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Placeholder::make('id_placeholder')
                    ->label('Número')
                    ->content(fn ($record) => $record?->code ?? 'NOVO'),

                Placeholder::make('created_at_placeholder')
                    ->label('Data de criação')
                    ->content(fn ($record) => $record?->created_at ? $record->created_at->format('d/m/Y') : '-'),

                Placeholder::make('created_by_placeholder')
                    ->label('Criado por')
                    ->content(fn ($record) => $record?->creatorName() ?? 'Sistema')
                    ->visible(fn ($record) => $record !== null)
                    ->columnSpanFull(),

                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->label('E-mail')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'Este e-mail já está em uso (talvez por um usuário excluído: use o filtro "Excluídos" na lista para restaurá-lo ou excluí-lo definitivamente).']),

                PhoneInput::make('phone')
                    ->label('Fone'),

                // No cadastro a senha provisória é gerada pelo sistema. Na edição, o admin
                // só preenche se quiser definir outra (o usuário a troca no próximo acesso).
                TextInput::make('password')
                    ->label('Senha')
                    ->password()
                    ->revealable()
                    ->rule(InitialAccess::rule())
                    ->helperText('Deixe em branco para manter a senha atual.')
                    ->dehydrated(fn ($state) => filled($state))
                    ->visible(fn ($livewire) => $livewire instanceof EditRecord),

                Select::make('user_role')
                    ->label('Perfil')
                    ->options(UserRoleEnum::options())
                    ->required(),

                Toggle::make('is_active')
                    ->label('Ativo')
                    ->default(true),

                Placeholder::make('managed_record_types_placeholder')
                    ->label('Cadastros que gerencia')
                    ->content(fn (?User $record) => static::managedNames($record?->managedRecordTypes()->orderBy('custom_record_types.name')->pluck('custom_record_types.name')))
                    ->visible(fn ($livewire, ?User $record) => static::showsManagedItems($livewire, $record)),

                Placeholder::make('managed_macroprocesses_placeholder')
                    ->label('Macroprocessos que gerencia')
                    ->content(fn (?User $record) => static::managedNames($record?->managedMacroprocesses()->orderBy('name')->pluck('name')))
                    ->visible(fn ($livewire, ?User $record) => static::showsManagedItems($livewire, $record)),

                Placeholder::make('managed_processes_placeholder')
                    ->label('Processos que gerencia')
                    ->content(fn (?User $record) => static::managedNames($record?->managedProcesses()->current()->orderBy('name')->pluck('name')))
                    ->visible(fn ($livewire, ?User $record) => static::showsManagedItems($livewire, $record)),

                ...array_filter([User::buildCustomFieldComponents()]),
            ]);
    }

    /**
     * Na visualização de um usuário Gestor, mostra o que ele gerencia.
     */
    protected static function showsManagedItems($livewire, ?User $record): bool
    {
        return $livewire instanceof ViewRecord && $record?->user_role === UserRoleEnum::GESTOR;
    }

    protected static function managedNames(?Collection $names): string
    {
        return $names?->isNotEmpty() ? $names->implode(', ') : 'Nenhum';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Número')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('custom_data', 'like', "%{$search}%")
                    )),

                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable(),

                TextColumn::make('user_role')
                    ->label('Perfil')
                    ->badge(),

                IconColumn::make('is_active')
                    ->label('Ativo')
                    ->boolean(),

                TextColumn::make('creator.name')
                    ->label('Criado por')
                    ->placeholder('Sistema')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Criado em')
                    ->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make()->label('Excluídos'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\RestoreAction::make(),
                Tables\Actions\ForceDeleteAction::make(),
            ])
            ->recordUrl(fn (User $record): string => Pages\ViewUser::getUrl(['record' => $record]));
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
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
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'view' => Pages\ViewUser::route('/{record}'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
