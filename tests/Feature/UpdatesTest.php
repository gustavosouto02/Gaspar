<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Filament\Pages\Updates;
use App\Models\User;
use App\Updates\BrowserInstallation;
use App\Updates\Release;
use App\Updates\Repository;
use App\Updates\UpdateManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class UpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_run_legacy_update_and_only_admin_can_view_updates(): void
    {
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::VIEWER]));
        $this->post('/update-system')->assertForbidden();
        $this->assertFalse(Updates::canAccess());
        $this->actingAs(User::factory()->create(['user_role' => UserRoleEnum::ADMIN]));
        $this->post('/update-system')->assertStatus(410);
        Livewire::test(Updates::class)->assertOk()->assertActionHidden('apply')->assertActionHidden('check');
    }

    public function test_browser_setup_requires_an_active_admin_with_a_permanent_password(): void
    {
        $user = User::factory()->create(['user_role' => UserRoleEnum::ADMIN, 'is_active' => true,
            'password' => bcrypt('secret'), 'must_change_password' => false]);
        $this->assertTrue(BrowserInstallation::admin($user->email, 'secret'));
        $this->assertFalse(BrowserInstallation::admin($user->email, 'wrong'));
        foreach (['must_change_password' => true, 'is_active' => false, 'user_role' => UserRoleEnum::VIEWER] as $field => $value) {
            $old = $user->$field;
            $user->forceFill([$field => $value])->save();
            $this->assertFalse(BrowserInstallation::admin($user->email, 'secret'));
            $user->forceFill([$field => $old])->save();
        }
    }

    public function test_signed_manifest_detects_tampering(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $data = '{"format":1,"tag":"v1.0.0"}';
        $signature = base64_encode(sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair)));
        $public = base64_encode(sodium_crypto_sign_publickey($pair));
        $this->assertSame('v1.0.0', Release::verify($data, $signature, $public)['tag']);
        $this->expectExceptionMessage('Assinatura inválida');
        Release::verify(str_replace('1.0.0', '1.0.1', $data), $signature, $public);
    }

    public function test_rejects_paths_to_local_data_and_outside_candidate(): void
    {
        Release::path('.env.example');
        foreach (['.env', '.candidate', '.gaspar/active', 'storage/app/installed.txt', 'bootstrap/cache/config.php', '/tmp/a', '../a', 'a/../b',
            'public/storage/file', 'C:\\test', "a\0b", 'database/database.sqlite'] as $path) {
            try {
                Release::path($path);
                $this->fail("Caminho aceito: $path");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('proibido', $e->getMessage());
            }
        }
    }

    public function test_delta_reuses_verified_files_without_inheriting_obsolete_files(): void
    {
        $dir = sys_get_temp_dir().'/gaspar-test-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            $pair = sodium_crypto_sign_keypair();
            $public = base64_encode(sodium_crypto_sign_publickey($pair));
            $files = [];
            foreach (['artisan', 'vendor/autoload.php', 'public/index.php', 'bootstrap/access.php', 'bin/verify-update.php'] as $path) {
                File::ensureDirectoryExists(dirname("$dir/$path"));
                file_put_contents("$dir/$path", 'old');
                $files[$path] = hash('sha256', $path === 'artisan' ? 'new' : 'old');
            }
            file_put_contents("$dir/obsolete.php", 'old');
            $data = json_encode(['format' => 1, 'tag' => 'v1.1.0', 'files' => $files]);
            $zip = new ZipArchive;
            $zip->open("$dir/patch.zip", ZipArchive::CREATE);
            $zip->addFromString('gaspar/release.json', $data);
            $zip->addFromString('gaspar/release.sig', base64_encode(sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair))));
            $zip->addFromString('gaspar/artisan', 'new');
            $zip->close();
            $dir = realpath($dir);
            Release::stage("$dir/patch.zip", $dir, "$dir/new", $public, 'v1.1.0');
            $this->assertFileDoesNotExist("$dir/new/obsolete.php");
            $this->assertSame('old', file_get_contents("$dir/artisan"));
            $this->assertSame('new', file_get_contents("$dir/new/artisan"));
            file_put_contents("$dir/vendor/autoload.php", 'tampered');
            $this->expectExceptionMessage('Arquivo ausente ou alterado');
            Release::stage("$dir/patch.zip", $dir, "$dir/bad", $public, 'v1.1.0');
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_public_github_lookup_accepts_only_stable_version_numbers(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.github.com/repos/gustavosouto02/Gaspar/releases/latest' => Http::sequence()
            ->push(['tag_name' => 'v1.2.3'])->push([], 404)->push(['tag_name' => '../nightly'])]);
        $repository = new Repository;
        $this->assertSame('v1.2.3', $repository->latest());
        $this->assertNull($repository->latest());
        $this->expectExceptionMessage('Tag inválida');
        $repository->latest();
    }

    public function test_unmanaged_checkout_refuses_to_apply_an_update(): void
    {
        $this->expectExceptionMessage('instalação versionada');
        app(UpdateManager::class)->apply('v2.0.0', true);
    }
}
