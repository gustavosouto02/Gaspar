<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\MailConfiguration;
use App\Http\Middleware\RunDailyDeadlineCheck;
use App\Models\User;
use App\Support\EnvFile;
use App\Support\MailSettings;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

class MailConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_porta_padronizada_decide_a_seguranca(): void
    {
        $this->assertSame('smtps', MailSettings::scheme(465, 'tls'));
        $this->assertSame('smtp', MailSettings::scheme(587, 'ssl'));
        $this->assertSame('smtps', MailSettings::scheme(2465, 'ssl'));
        $this->assertSame('smtp', MailSettings::scheme(2465, 'auto'));
    }

    public function test_remetente_funciona_quando_usuario_nao_e_email(): void
    {
        $this->assertSame('a@x.com', MailSettings::fromAddress(null, 'a@x.com', 'smtp.x.com'));
        $this->assertSame('no-reply@x.com', MailSettings::fromAddress(null, 'apikey', 'smtp.x.com'));
        $this->assertSame('b@y.com', MailSettings::fromAddress('b@y.com', 'apikey', 'smtp.x.com'));
        $this->assertSame('log', MailSettings::env([])['MAIL_MAILER']);
    }

    public function test_senha_com_caracteres_especiais_e_lida_como_digitada(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($path, "# MAIL_HOST=antigo\n");
        $password = 'a b#c"d\'e\\f$1${APP_KEY}';

        EnvFile::update(['MAIL_HOST' => 'mail.x.com', 'MAIL_PASSWORD' => $password], $path);
        $env = Dotenv::parse(file_get_contents($path));
        unlink($path);

        $this->assertSame('mail.x.com', $env['MAIL_HOST']);
        $this->assertSame($password, $env['MAIL_PASSWORD']);
    }

    public function test_somente_admin_acessa_a_configuracao(): void
    {
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::ADMIN]));
        Livewire::test(MailConfiguration::class)->assertOk();

        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::EXECUTOR]));
        $this->assertFalse(MailConfiguration::canAccess());
    }

    public function test_teste_mostra_o_erro_do_servidor(): void
    {
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::ADMIN]));

        Livewire::test(MailConfiguration::class)
            ->fillForm(['host' => '127.0.0.1', 'port' => 1, 'security' => 'auto'])
            ->call('sendTest')
            ->assertNotified('O servidor recusou o envio');
    }

    public function test_alertas_rodam_uma_vez_por_dia_pelo_acesso_apos_o_horario(): void
    {
        config(['gaspar.deadlines.run_on_request' => true]);
        $lock = storage_path('app/installed.txt');
        $created = ! file_exists($lock) && file_put_contents($lock, 'test');

        Artisan::shouldReceive('call')->once()->with('app:check-demand-deadlines');
        $run = fn () => (new RunDailyDeadlineCheck)->terminate(new Request, new Response);

        try {
            $this->travelTo('2026-12-07 10:00:00'); // 07h em Brasília
            $run();
            $this->travelTo('2026-12-07 12:00:00');
            $run();
            $run();
        } finally {
            $created && unlink($lock);
        }
    }
}
