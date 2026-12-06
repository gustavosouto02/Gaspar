<?php

namespace App\Filament\Resources\CustomEntityResource\RelationManagers;

use App\Enums\UserRoleEnum;
use App\Filament\Resources\Concerns\LocksProcessStructure;
use App\Filament\Resources\Concerns\SwitchesSystematizationMode;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class MembersRelationManager extends RelationManager
{
    use LocksProcessStructure;
    use SwitchesSystematizationMode;

    protected static string $relationship = 'members';

    protected static ?string $title = 'Papéis no Processo';

    protected static ?string $modelLabel = 'Papel';

    protected static ?string $pluralModelLabel = 'Papéis';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('user_id')
                    ->label('Usuário')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->placeholder('Selecione o usuário...'),

                Forms\Components\Select::make('process_role_id')
                    ->label('Papel no Processo')
                    ->relationship('processRole', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->placeholder('Selecione o papel...')
                    ->helperText('Ex: Aprovador, Demandante, Validador'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(fn () => $this->structureLockedNotice())
            ->recordTitleAttribute('user.name')
            ->columns([
                Tables\Columns\TextColumn::make('user.code')
                    ->label('Número')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Usuário')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('user.user_role')
                    ->label('Perfil do Sistema')
                    ->badge()
                    ->sortable()
                    ->visible(fn () => auth()->user()?->user_role === UserRoleEnum::ADMIN),

                Tables\Columns\TextColumn::make('processRole.name')
                    ->label('Papel no Processo')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Vincular Papel')
                    ->color('primary')
                    ->modalHeading('Vincular Papel')
                    ->modalSubmitActionLabel('Vincular')
                    // O Filament não tem um setter só para o rótulo do "criar outro": o botão é redeclarado
                    ->extraModalFooterActions(fn (Tables\Actions\CreateAction $action): array => [
                        $action->makeModalSubmitAction('createAnother', arguments: ['another' => true])
                            ->label('Salvar e vincular outro'),
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }
}
