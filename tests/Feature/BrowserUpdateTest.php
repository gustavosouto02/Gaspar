<?php

namespace Tests\Feature;

use App\Updates\BrowserInstallation;
use App\Updates\CodeArchive;
use App\Updates\Repository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class BrowserUpdateTest extends TestCase
{
    private string $dir;
    private string $pair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/gaspar-steps-'.bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);
        $this->dir = realpath($this->dir);
        $this->pair = sodium_crypto_sign_keypair();
        $GLOBALS['gasparHome'] = $this->dir;
        mkdir("$this->dir/bootstrap");
        file_put_contents("$this->dir/bootstrap/release.pub", base64_encode(sodium_crypto_sign_publickey($this->pair)));
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['gasparHome']);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function signed(array $data): array
    {
        $json = json_encode(['format' => 1] + $data, JSON_THROW_ON_ERROR);

        return [$json, base64_encode(sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($this->pair)))];
    }

    private function inventory(string $dir): void
    {
        [$json, $sig] = $this->signed(['tag' => 'v1.0.1', 'files' => [
            'vendor/example/lib.php' => hash('sha256', 'original'),
            'artisan' => hash('sha256', 'keep'),
        ]]);
        file_put_contents("$dir/release.json", $json);
        file_put_contents("$dir/release.sig", $sig);
    }

    public function test_panel_finds_a_signed_intermediate_version_and_rejects_an_unrelated_inventory(): void
    {
        $original = base_path();
        $this->inventory($this->dir);
        $hash = hash_file('sha256', "$this->dir/release.json");
        $latest = 'v1.0.9';
        $next = 'v1.0.4';
        $requests = [];
        foreach ([$latest => ['v1.0.6' => [], $next => []], $next => ['v1.0.1' => [
            'inventory' => $hash, 'delta' => ['name' => 'delta.zip', 'size' => 300],
        ]]] as $tag => $sources) {
            [$json, $sig] = $this->signed(['tag' => $tag, 'sources' => $sources, 'breaking' => false, 'commit' => 'test']);
            $requests["*/$tag/manifest.json"] = Http::response($json);
            $requests["*/$tag/manifest.sig"] = Http::response($sig);
        }
        [$json, $sig] = $this->signed(['tag' => $next, 'commit' => 'test', 'files' => ['database/migrations/new.php' => 'hash']]);
        $requests["*/$next/release.json"] = Http::response($json);
        $requests["*/$next/release.sig"] = Http::response($sig);
        Http::preventStrayRequests();
        Http::fake($requests);
        try {
            $this->app->setBasePath($this->dir);
            $repo = new Repository;
            $plan = $repo->nextPlan($latest, BrowserInstallation::key());
            $this->assertSame($next, $plan['tag']);
            $this->assertSame($latest, $plan['latest']);
            $this->assertTrue($plan['needs_database']);
            $this->assertSame('delta.zip', $plan['package']['name']);
            [$json, $sig] = $this->signed(['tag' => 'v1.0.1', 'files' => []]);
            file_put_contents("$this->dir/release.json", $json);
            file_put_contents("$this->dir/release.sig", $sig);
            $this->expectExceptionMessage('Origem não homologada');
            $repo->nextPlan($latest, BrowserInstallation::key());
        } finally {
            $this->app->setBasePath($original);
        }
    }

    public function test_compaction_keeps_previous_active_and_all_local_data_and_checks_the_archive(): void
    {
        $root = BrowserInstallation::state();
        $active = 'aaaaaaaaaaaaaaaa';
        $previous = 'bbbbbbbbbbbbbbbb';
        $old = 'cccccccccccccccc';
        foreach ([$previous, $active, $old] as $id) {
            File::ensureDirectoryExists("$root/operations/$id");
            $dir = "$root/versions/$id";
            File::ensureDirectoryExists("$dir/vendor/example");
            File::ensureDirectoryExists("$dir/storage/app");
            $this->inventory($dir);
            file_put_contents("$dir/.managed", 'browser');
            file_put_contents("$dir/.env", 'configuração');
            file_put_contents("$dir/vendor/example/lib.php", 'original');
            file_put_contents("$dir/vendor/custom.txt", 'local');
            file_put_contents("$dir/storage/app/prova.txt", 'anexo');
            file_put_contents("$root/operations/$id/backup.sql", 'backup');
            BrowserInstallation::record(['id' => $id], 'Ativada');
        }
        file_put_contents("$root/active", $active);
        $this->assertNull(CodeArchive::eligible());
        file_put_contents("$root/operations/$active/previous", $previous);
        $this->assertSame($old, CodeArchive::eligible());
        $offset = 0;
        $base = "$root/versions/$old";
        file_put_contents("$base/vendor/example/lib.php", 'customizado');
        try {
            CodeArchive::batch($old, $offset);
            $this->fail('Compactação de arquivo alterado.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('alterada', $e->getMessage());
        }
        $this->assertSame('customizado', file_get_contents("$base/vendor/example/lib.php"));
        file_put_contents("$base/vendor/example/lib.php", 'original');
        $this->assertTrue(CodeArchive::batch($old, $offset));
        $this->assertFileDoesNotExist("$base/vendor/example/lib.php");
        $zip = new ZipArchive;
        $this->assertTrue($zip->open("$root/operations/$old/vendor-0.zip"));
        $this->assertSame('original', $zip->getFromName('vendor/example/lib.php'));
        $zip->close();
        foreach ([$previous, $active] as $id) {
            $this->assertSame('original', file_get_contents("$root/versions/$id/vendor/example/lib.php"));
        }
        $this->assertSame('configuração', file_get_contents("$base/.env"));
        $this->assertSame('local', file_get_contents("$base/vendor/custom.txt"));
        $this->assertSame('anexo', file_get_contents("$base/storage/app/prova.txt"));
        $this->assertSame('backup', file_get_contents("$root/operations/$old/backup.sql"));
        $this->assertNull(CodeArchive::eligible());
    }
}
