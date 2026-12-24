<?php

namespace Tests\Feature;

use App\Enums\UserRoleEnum;
use App\Http\Controllers\InstaladorController;
use App\Models\User;
use App\Updates\BrowserInstallation;
use App\Updates\BrowserUninstall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/** Instalação nova e desinstalação completa da entrada versionada pelo navegador. */
class BrowserInstallUninstallTest extends TestCase
{
    use RefreshDatabase;

    private string $account;

    private string $home;

    private string $original;

    private $pair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = base_path();
        $this->account = realpath(tap(sys_get_temp_dir().'/gaspar-conta-'.bin2hex(random_bytes(6)), fn ($dir) => mkdir($dir, 0700)));
        $this->home = "$this->account/gaspar-novo/gaspar";
        foreach (['bootstrap', '.gaspar', 'storage/app', 'entrada-cpanel'] as $dir) {
            mkdir("$this->home/$dir", 0700, true);
        }
        file_put_contents("$this->home/artisan", '<?php');
        file_put_contents("$this->home/release.json", '{}');
        file_put_contents("$this->home/release.sig", 'x');
        $this->pair = sodium_crypto_sign_keypair();
        file_put_contents("$this->home/bootstrap/release.pub", base64_encode(sodium_crypto_sign_publickey($this->pair)));
        foreach (['index.php', '.htaccess'] as $file) {
            copy($this->original."/entrada-cpanel/$file", "$this->home/entrada-cpanel/$file");
        }
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->original);
        foreach (['gasparHome', 'gasparFresh', 'gasparAccess', 'gasparExternalDatabase'] as $key) {
            if ($key === 'gasparAccess' && isset($GLOBALS[$key]) && is_resource($GLOBALS[$key])) {
                fclose($GLOBALS[$key]);
            }
            unset($GLOBALS[$key]);
        }
        File::deleteDirectory($this->account);
        parent::tearDown();
    }

    private function sign(string $tag): void
    {
        $json = json_encode(['format' => 1, 'tag' => $tag, 'files' => ['artisan' => hash('sha256', '<?php')]], JSON_THROW_ON_ERROR);
        file_put_contents("$this->home/release.json", $json);
        file_put_contents("$this->home/release.sig", base64_encode(sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($this->pair))));
    }

    private function publicHtml(): string
    {
        mkdir("$this->account/public_html", 0700);
        foreach (['index.php', '.htaccess'] as $file) {
            copy("$this->home/entrada-cpanel/$file", "$this->account/public_html/$file");
        }

        return "$this->account/public_html";
    }

    private function versionedHome(): void
    {
        foreach (['.gaspar/versions/aaaaaaaaaaaaaaaa', '.gaspar/operations/aaaaaaaaaaaaaaaa'] as $dir) {
            mkdir("$this->home/$dir", 0700, true);
        }
        file_put_contents("$this->home/.env", "DB_DATABASE=gus_ativo\nDB_USERNAME=gus\nDB_PASSWORD=segredo\n");
        file_put_contents("$this->home/.gaspar/versions/aaaaaaaaaaaaaaaa/.env", "DB_DATABASE=gus_ativo\n");
        file_put_contents("$this->home/.gaspar/operations/aaaaaaaaaaaaaaaa/.env", "DB_DATABASE=gus_antigo\nDB_USERNAME=gus\n");
        file_put_contents("$this->home/.gaspar/operations/aaaaaaaaaaaaaaaa/next.env", "DB_DATABASE=gus_novo\n");
        file_put_contents("$this->home/.gaspar/operations/aaaaaaaaaaaaaaaa/backup.sql", 'dados pessoais');
        file_put_contents("$this->home/.gaspar/history.jsonl", "{}\n");
        file_put_contents("$this->home/storage/app/installed.txt", 'ok');
    }

    // ── Instalação nova ────────────────────────────────────────────────────────

    public function test_instalacao_nova_fica_no_mesmo_estado_de_uma_instalacao_adotada(): void
    {
        $this->sign('v1.4.0');
        file_put_contents("$this->home/.gaspar/fresh", 'fresh');
        file_put_contents("$this->home/storage/app/installed.txt", 'ok');
        $GLOBALS['gasparHome'] = $this->home;
        $this->app->setBasePath($this->home);

        BrowserInstallation::enrollFresh();

        $this->assertSame('browser', file_get_contents("$this->home/.managed"));
        $this->assertSame('installed', file_get_contents("$this->home/.managed-installed"));
        $this->assertSame('initial', file_get_contents("$this->home/.gaspar/active"));
        $this->assertFileDoesNotExist("$this->home/.gaspar/fresh");
        $this->assertDirectoryExists("$this->home/.gaspar/versions");
        $this->assertDirectoryExists("$this->home/.gaspar/operations");
        $history = json_decode(trim(file_get_contents("$this->home/.gaspar/history.jsonl")), true);
        $this->assertSame(['Instalação nova', 'v1.4.0', 'Ativada'], [$history['from'], $history['to'], $history['status']]);
    }

    public function test_nao_registra_a_instalacao_antes_de_o_assistente_terminar(): void
    {
        $this->sign('v1.4.0');
        $GLOBALS['gasparHome'] = $this->home;
        $this->app->setBasePath($this->home);

        $this->expectException(RuntimeException::class);
        try {
            BrowserInstallation::enrollFresh();
        } finally {
            $this->assertFileDoesNotExist("$this->home/.managed");
            $this->assertFileDoesNotExist("$this->home/.gaspar/active");
        }
    }

    private function entry(): void
    {
        foreach (['sodium_crypto_sign_verify_detached', 'flock'] as $function) {
            if (! function_exists($function)) {
                $this->markTestSkipped("Falta $function.");
            }
        }
        if (! extension_loaded('pdo_mysql') || ! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('Faltam pdo_mysql ou zip.');
        }
        require_once $this->original.'/bootstrap/host-entry.php';
    }

    public function test_pacote_recem_extraido_segue_para_o_assistente_de_instalacao(): void
    {
        $this->entry();

        $this->assertSame($this->home, gasparHostedBase($this->home, "$this->home/.gaspar"));
        $this->assertTrue($GLOBALS['gasparFresh']);
        $this->assertFileExists("$this->home/.gaspar/fresh");
        $this->assertArrayNotHasKey('gasparSetup', $GLOBALS);
    }

    public function test_o_env_criado_automaticamente_nao_tira_a_instalacao_do_modo_novo(): void
    {
        $this->entry();
        gasparHostedBase($this->home, "$this->home/.gaspar");
        unset($GLOBALS['gasparFresh']);
        fclose($GLOBALS['gasparAccess']);
        file_put_contents("$this->home/.env", "APP_KEY=base64:x\n");

        $this->assertSame($this->home, gasparHostedBase($this->home, "$this->home/.gaspar"));
        $this->assertTrue($GLOBALS['gasparFresh']);
    }

    public function test_queda_antes_do_registro_final_e_corrigida_no_proximo_acesso(): void
    {
        $this->entry();
        file_put_contents("$this->home/.env", "APP_KEY=base64:x\n");
        file_put_contents("$this->home/.managed-installed", 'installed');
        file_put_contents("$this->home/storage/app/installed.txt", 'ok');

        $this->assertSame($this->home, gasparHostedBase($this->home, "$this->home/.gaspar"));

        $this->assertArrayNotHasKey('gasparFresh', $GLOBALS);
        $this->assertSame('initial', file_get_contents("$this->home/.gaspar/active"));
        $this->assertSame('browser', file_get_contents("$this->home/.managed"));
    }

    // ── Desinstalação ──────────────────────────────────────────────────────────

    public function test_botao_de_desinstalar_vale_para_instalacao_simples_e_para_a_versionada_pelo_navegador(): void
    {
        $this->assertTrue(InstaladorController::uninstallAvailable(null, false));
        $this->assertTrue(InstaladorController::uninstallAvailable($this->home, true));
        $this->assertFalse(InstaladorController::uninstallAvailable(null, true));
    }

    public function test_recusa_alvos_que_nao_sao_a_raiz_de_uma_instalacao(): void
    {
        $this->assertSame($this->home, BrowserUninstall::guard($this->home));

        $semChave = "$this->account/outra";
        mkdir("$semChave/.gaspar", 0700, true);
        $publica = "$this->account/public_html/x/y";
        mkdir($publica, 0700, true);
        foreach ([$semChave, $this->account, '/', $publica] as $alvo) {
            try {
                BrowserUninstall::guard($alvo);
                $this->fail("Aceitou $alvo.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_recusa_a_pasta_publica_mesmo_com_os_arquivos_do_pacote(): void
    {
        $publica = "$this->account/public_html";
        mkdir("$publica/bootstrap", 0700, true);
        mkdir("$publica/.gaspar");
        file_put_contents("$publica/bootstrap/release.pub", 'x');
        file_put_contents("$publica/artisan", 'x');

        $this->expectException(RuntimeException::class);
        BrowserUninstall::guard($publica);
    }

    public function test_recusa_enquanto_ha_atualizacao_em_andamento(): void
    {
        file_put_contents("$this->home/.gaspar/work.json", json_encode(['until' => time() + 120]));

        $this->expectExceptionMessage('atualização em andamento');
        BrowserUninstall::guard($this->home);
    }

    public function test_aceita_uma_atualizacao_que_ja_expirou(): void
    {
        file_put_contents("$this->home/.gaspar/work.json", json_encode(['until' => time() - 5]));

        $this->assertSame($this->home, BrowserUninstall::guard($this->home));
    }

    public function test_levanta_todos_os_bancos_da_instalacao_e_ignora_nomes_invalidos(): void
    {
        $this->versionedHome();
        file_put_contents("$this->home/.gaspar/operations/aaaaaaaaaaaaaaaa/.env", "DB_DATABASE=gus_antigo\nDB_USERNAME=gus\n");
        mkdir("$this->home/.gaspar/operations/bbbbbbbbbbbbbbbb");
        file_put_contents("$this->home/.gaspar/operations/bbbbbbbbbbbbbbbb/.env", "DB_DATABASE=nome;DROP\n");
        $this->app->setBasePath($this->home);

        $names = array_column(BrowserUninstall::databases($this->home), 'name');
        sort($names);

        $this->assertSame(['gus_antigo', 'gus_ativo', 'gus_novo'], $names);
        $this->assertSame('segredo', BrowserUninstall::databases($this->home)[0]['password']);
    }

    public function test_arquivos_de_entrada_so_sao_removidos_quando_identicos_aos_do_pacote(): void
    {
        $public = $this->publicHtml();
        mkdir("$public/outro");
        file_put_contents("$public/outro/index.php", 'site de outra pessoa');
        file_put_contents("$public/outro/.htaccess", 'outra regra');
        mkdir("$public/meio");
        copy("$this->home/entrada-cpanel/index.php", "$public/meio/index.php");
        file_put_contents("$public/meio/.htaccess", 'alterado');

        $entries = BrowserUninstall::entries($this->home);

        $this->assertEqualsCanonicalizing(["$public/index.php", "$public/.htaccess"], $entries['remove']);
        $this->assertSame(["$public/meio/index.php"], $entries['keep']);
    }

    private function adminUninstall(): \Illuminate\Testing\TestResponse
    {
        $admin = User::factory()->create(['user_role' => UserRoleEnum::ADMIN]);

        return $this->actingAs($admin)->withSession([InstaladorController::UNINSTALL_AUTHORIZATION_KEY => [
            'user_id' => $admin->id, 'expires_at' => now()->addMinute()->getTimestamp(),
        ]])->get('/desinstalar/executar');
    }

    public function test_desinstalacao_apaga_versoes_backups_pacotes_e_arquivos_de_entrada(): void
    {
        $this->versionedHome();
        $public = $this->publicHtml();
        file_put_contents("$this->account/gaspar-novo/gaspar-v1.4.0.zip", 'zip');
        file_put_contents("$this->account/gaspar-novo/gaspar.zip", 'zip');
        config(['app.installed_file_path' => "$this->home/storage/app/installed.txt"]);
        $GLOBALS['gasparHome'] = $this->home;

        $response = $this->adminUninstall();

        $response->assertOk()
            ->assertSee('Gaspar Desinstalado com Sucesso')
            ->assertSee('Versões, backups e histórico de atualizações removidos')
            ->assertSee('Bancos de dados MySQL')
            ->assertSee("$public/index.php");
        $this->assertDirectoryDoesNotExist($this->home);
        $this->assertDirectoryDoesNotExist("$this->account/gaspar-novo");
        $this->assertFileDoesNotExist("$public/index.php");
        $this->assertFileDoesNotExist("$public/.htaccess");
        $this->assertDirectoryExists($this->account);
    }

    public function test_desinstalacao_preserva_o_que_nao_e_do_gaspar(): void
    {
        $this->versionedHome();
        $public = $this->publicHtml();
        file_put_contents("$public/.htaccess", 'regra do cliente');
        file_put_contents("$this->account/gaspar-novo/anotacoes.txt", 'meu');
        file_put_contents("$this->account/gaspar-novo/gaspar-v1.4.0.zip", 'zip');
        file_put_contents("$this->account/gaspar-novo/relatorio.zip", 'zip');
        config(['app.installed_file_path' => "$this->home/storage/app/installed.txt"]);
        $GLOBALS['gasparHome'] = $this->home;

        $this->adminUninstall()->assertOk()->assertSee('foi mantido porque difere do pacote');

        $this->assertDirectoryDoesNotExist($this->home);
        $this->assertFileDoesNotExist("$this->account/gaspar-novo/gaspar-v1.4.0.zip");
        $this->assertFileExists("$this->account/gaspar-novo/anotacoes.txt");
        $this->assertFileExists("$this->account/gaspar-novo/relatorio.zip");
        $this->assertFileExists("$public/index.php");
        $this->assertSame('regra do cliente', file_get_contents("$public/.htaccess"));
    }

    public function test_desinstalacao_nao_apaga_nada_durante_uma_atualizacao(): void
    {
        $this->versionedHome();
        file_put_contents("$this->home/.gaspar/work.json", json_encode(['until' => time() + 120]));
        config(['app.installed_file_path' => "$this->home/storage/app/installed.txt"]);
        $GLOBALS['gasparHome'] = $this->home;

        $this->adminUninstall()->assertStatus(409);

        $this->assertFileExists("$this->home/.gaspar/operations/aaaaaaaaaaaaaaaa/backup.sql");
        $this->assertFileExists("$this->home/.env");
    }
}
