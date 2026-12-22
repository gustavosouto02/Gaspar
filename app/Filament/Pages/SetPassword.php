<?php

namespace App\Filament\Pages;

use App\Support\InitialAccess;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;

class SetPassword extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'definir-senha';

    protected static ?string $title = 'Defina sua senha';

    protected static string $view = 'filament.pages.set-password';

    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public function mount(): void
    {
        // Quem não tem pendência não precisa estar aqui
        if (! auth()->user()->must_change_password) {
            $this->redirect(MyDemands::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                TextInput::make('password')
                    ->label('Nova senha')
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(InitialAccess::rule())
                    ->same('passwordConfirmation')
                    ->helperText('Mínimo de 8 caracteres, com letras e números.')
                    ->validationAttribute('senha'),
                TextInput::make('passwordConfirmation')
                    ->label('Confirmar nova senha')
                    ->password()
                    ->revealable()
                    ->required()
                    ->dehydrated(false),
            ]);
    }

    public function save(): void
    {
        $user = auth()->user();
        $password = $this->form->getState()['password'];

        if (Hash::check($password, $user->password)) {
            $this->addError('data.password', 'A nova senha deve ser diferente da senha provisória.');

            return;
        }

        $user->forceFill(['password' => $password, 'must_change_password' => false])->save();

        // Mantém a sessão válida após a troca (AuthenticateSession compara o hash da senha)
        session()->put(['password_hash_'.Filament::getAuthGuard() => $user->getAuthPassword()]);

        Notification::make()->title('Senha definida com sucesso')->success()->send();

        $this->redirect(MyDemands::getUrl());
    }
}
