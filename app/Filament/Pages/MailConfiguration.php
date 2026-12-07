<?php

namespace App\Filament\Pages;

use App\Support\EnvFile;
use App\Support\MailSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailConfiguration extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'configuracao-de-email';

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationGroup = 'Administração';

    protected static ?string $navigationLabel = 'Configuração de E-mail';

    protected static ?string $title = 'Configuração de E-mail';

    protected static string $view = 'filament.pages.mail-configuration';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $smtp = config('mail.mailers.smtp');

        // A senha nunca é enviada ao navegador; em branco significa "manter a atual"
        $this->form->fill([
            'host' => config('mail.default') === 'smtp' ? $smtp['host'] : null,
            'port' => $smtp['port'],
            'security' => $smtp['scheme'] === 'smtps' ? 'ssl' : 'auto',
            'username' => $smtp['username'],
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'test_recipient' => auth()->user()?->email,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('Servidor de saída (SMTP)')
                    ->description('Use os dados que o seu provedor de e-mail informa para "SMTP" ou "servidor de saída".')
                    ->columns(2)
                    ->schema([
                        TextInput::make('host')
                            ->label('Servidor SMTP')
                            ->placeholder('mail.seudominio.com.br')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('port')
                            ->label('Porta')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(65535)
                            ->required(),
                        Select::make('security')
                            ->label('Segurança')
                            ->options(MailSettings::SECURITY_OPTIONS)
                            ->selectablePlaceholder(false)
                            ->required(),
                        TextInput::make('username')
                            ->label('Usuário')
                            ->helperText('Normalmente o e-mail completo.')
                            ->maxLength(255),
                        TextInput::make('password')
                            ->label('Senha')
                            ->password()
                            ->autocomplete('new-password')
                            ->helperText('Deixe em branco para manter a senha atual.')
                            ->maxLength(255),
                        TextInput::make('from_address')
                            ->label('E-mail do remetente')
                            ->email()
                            ->helperText('Em branco, usa o usuário.')
                            ->maxLength(255),
                        TextInput::make('from_name')
                            ->label('Nome do remetente')
                            ->maxLength(150),
                    ]),
                Section::make('Teste')
                    ->schema([
                        TextInput::make('test_recipient')
                            ->label('Enviar e-mail de teste para')
                            ->email(),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Enviar e-mail de teste')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->action(fn () => $this->sendTest()),
            Action::make('save')
                ->label('Salvar')
                ->action(fn () => $this->save()),
        ];
    }

    /**
     * Testa o que está no formulário, antes mesmo de salvar.
     */
    public function sendTest(): void
    {
        $env = $this->envFromForm();
        $recipient = $this->data['test_recipient'] ?? null;

        if (blank($recipient)) {
            $this->addError('data.test_recipient', 'Informe o destinatário do teste.');

            return;
        }

        try {
            Mail::build($this->mailerConfig($env))->raw(
                'Este é um e-mail de teste do Gaspar. Se ele chegou, o envio está funcionando.',
                fn ($message) => $message
                    ->from($env['MAIL_FROM_ADDRESS'], $env['MAIL_FROM_NAME'])
                    ->to($recipient)
                    ->subject('Teste de e-mail - Gaspar'),
            );
        } catch (Throwable $e) {
            Notification::make()
                ->danger()
                ->title('O servidor recusou o envio')
                ->body(e($e->getMessage()))
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title("E-mail de teste enviado para {$recipient}")
            ->body('Se a configuração for diferente da salva, clique em Salvar.')
            ->send();
    }

    public function save(): void
    {
        if (! EnvFile::update($this->envFromForm())) {
            Notification::make()
                ->danger()
                ->title('Não foi possível gravar o arquivo .env')
                ->body('Verifique a permissão de escrita no servidor.')
                ->send();

            return;
        }

        // Descarta a configuração em cache para o .env novo valer no próximo acesso
        Artisan::call('config:clear');

        Notification::make()->success()->title('Configuração de e-mail salva')->send();
    }

    protected function envFromForm(): array
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        if (blank($data['password'] ?? null)) {
            // Só reaproveita a senha salva no mesmo servidor, para não entregá-la a outro host
            $sameServer = $data['host'] === config('mail.mailers.smtp.host')
                && (string) ($data['username'] ?? '') === (string) config('mail.mailers.smtp.username');

            $data['password'] = $sameServer ? config('mail.mailers.smtp.password') : '';
        }

        return MailSettings::env($data);
    }

    protected function mailerConfig(array $env): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $env['MAIL_SCHEME'],
            'host' => $env['MAIL_HOST'],
            'port' => (int) $env['MAIL_PORT'],
            'username' => $env['MAIL_USERNAME'] ?: null,
            'password' => $env['MAIL_PASSWORD'] ?: null,
            'timeout' => config('mail.mailers.smtp.timeout'),
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ];
    }
}
