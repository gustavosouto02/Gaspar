<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\ControlPanel;
use App\Http\Controllers\InstaladorController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class UninstallTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    private string $tempProjectDir;

    protected function setUp(): void
    {
        parent::setUp();

        // Simula o cPanel: <raiz>/gaspar.zip ao lado da pasta extraída <raiz>/gaspar
        $this->tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gaspar_uninstall_test_' . uniqid();
        $this->tempProjectDir = $this->tempRoot . '/gaspar';
        mkdir($this->tempProjectDir, 0777, true);
        file_put_contents($this->tempRoot . '/gaspar.zip', 'zip');
        mkdir($this->tempProjectDir . '/storage/framework/views', 0777, true);
        file_put_contents($this->tempProjectDir . '/storage/framework/views/a.php', 'x');
        mkdir($this->tempProjectDir . '/app/Http', 0777, true);
        mkdir($this->tempProjectDir . '/storage/app', 0777, true);
        mkdir($this->tempProjectDir . '/public', 0777, true);

        file_put_contents($this->tempProjectDir . '/.env', "APP_NAME=Gaspar\nDB_DATABASE=gaspar_test\n");
        file_put_contents($this->tempProjectDir . '/.htaccess', "RewriteEngine On\n");
        file_put_contents($this->tempProjectDir . '/app/Http/Controller.php', "<?php // dummy\n");
        file_put_contents($this->tempProjectDir . '/storage/app/installed.txt', now()->toIso8601String());

        config([
            'app.uninstall_root_path' => $this->tempProjectDir,
            'app.installed_file_path' => $this->tempProjectDir . '/storage/app/installed.txt',
        ]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempRoot)) {
            InstaladorController::deleteDirectoryRecursively($this->tempRoot);
        }

        parent::tearDown();
    }

    public function test_non_admin_cannot_execute_uninstall(): void
    {
        $user = User::factory()->create([
            'user_role' => UserRoleEnum::VIEWER,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->authorizationFor($user))
            ->get('/desinstalar/executar');

        $response->assertStatus(403);
        $this->assertDirectoryExists($this->tempProjectDir);
        $this->assertFileExists($this->tempProjectDir . '/.env');
    }

    public function test_admin_uninstall_wipes_database_and_deletes_entire_project_directory(): void
    {
        $admin = User::factory()->create([
            'user_role' => UserRoleEnum::ADMIN,
        ]);

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertDirectoryExists($this->tempProjectDir);

        $response = $this->actingAs($admin)
            ->withSession($this->authorizationFor($admin))
            ->get('/desinstalar/executar');

        $response->assertStatus(200);
        $response->assertSee('Gaspar Desinstalado com Sucesso');
        $response->assertSee('Pasta do projeto e todos os arquivos excluídos do Gerenciador de Arquivos.');

        // Verifica que todas as tabelas foram apagadas (db:wipe)
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('demands'));

        // Verifica que a pasta inteira do projeto e seus arquivos (.env, .htaccess, subpastas) foram apagados
        $this->assertDirectoryDoesNotExist($this->tempProjectDir);

        // O gaspar.zip enviado ao servidor também é removido
        $this->assertFileDoesNotExist($this->tempRoot . '/gaspar.zip');
    }

    public function test_admin_typing_the_url_without_confirming_does_not_uninstall(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);

        $this->actingAs($admin)->get('/desinstalar/executar')->assertForbidden();
        $this->actingAs($admin)
            ->withSession($this->authorizationFor($admin, -1))
            ->get('/desinstalar/executar')
            ->assertForbidden();

        $this->assertDirectoryExists($this->tempProjectDir);
        $this->assertTrue(Schema::hasTable('users'));
    }

    public function test_wizard_with_the_right_password_authorizes_the_uninstall(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);

        Livewire::actingAs($admin)
            ->test(ControlPanel::class)
            ->callAction('uninstall', [
                'confirm_understood' => true,
                'password' => 'password',
                'confirm_final' => true,
            ])
            ->assertHasNoActionErrors()
            ->assertRedirect(route('desinstalar.executar'));

        $this->assertSame($admin->id, session(InstaladorController::UNINSTALL_AUTHORIZATION_KEY)['user_id']);
    }

    public function test_wizard_rejects_wrong_password_and_missing_confirmations(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);

        Livewire::actingAs($admin)
            ->test(ControlPanel::class)
            ->callAction('uninstall', [
                'confirm_understood' => false,
                'password' => 'errada',
                'confirm_final' => false,
            ])
            ->assertHasActionErrors(['confirm_understood', 'password', 'confirm_final'])
            ->assertNoRedirect();

        $this->assertNull(session(InstaladorController::UNINSTALL_AUTHORIZATION_KEY));
    }

    public function test_uninstall_button_is_visible_only_to_admin(): void
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);
        Livewire::actingAs($admin)->test(ControlPanel::class)->assertActionVisible('uninstall');

        $viewer = User::factory()->create(['user_role' => UserRoleEnum::VIEWER]);
        Livewire::actingAs($viewer)->test(ControlPanel::class)->assertActionHidden('uninstall');
    }

    private function authorizationFor(User $user, int $seconds = 60): array
    {
        return [InstaladorController::UNINSTALL_AUTHORIZATION_KEY => [
            'user_id' => $user->id,
            'expires_at' => now()->addSeconds($seconds)->getTimestamp(),
        ]];
    }
}
