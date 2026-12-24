<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use App\Enums\UserRoleEnum;
use App\Support\EnvFile;
use App\Support\MailSettings;
use App\Updates\BrowserInstallation;
use App\Updates\BrowserUninstall;
use PDO;
use Exception;

class InstaladorController extends Controller
{
    /**
     * Chave de sessão gravada pelo assistente do Painel de Controle após as confirmações e a senha.
     */
    public const UNINSTALL_AUTHORIZATION_KEY = 'uninstall_authorization';

    /**
     * A instalação simples e a versionada pelo navegador podem ser removidas pelo painel.
     * A versionada por link current continua exigindo remoção manual.
     */
    public static function uninstallAvailable(?string $browserHome, bool $managed): bool
    {
        return $browserHome !== null || ! $managed;
    }

    /**
     * Exibe o formulário de instalação.
     */
    public function instalar()
    {
        if ($this->isInstalled()) {
            return redirect(url('admin'));
        }

        return view('instalar');
    }

    /**
     * Testa o e-mail com o que está digitado no assistente, antes de instalar.
     * Só existe durante a instalação: depois dela, o teste fica no painel, restrito ao administrador.
     */
    public function testarEmail(Request $request)
    {
        abort_if($this->isInstalled(), 403);

        $data = Validator::make($request->all(), [
            'mail_host'           => 'required|string|max:255',
            'mail_port'           => 'nullable|integer|min:1|max:65535',
            'mail_encryption'     => 'nullable|string|in:auto,ssl,tls',
            'mail_username'       => 'nullable|string|max:255',
            'mail_password'       => 'nullable|string|max:255',
            'mail_from_address'   => 'nullable|email|max:255',
            'mail_from_name'      => 'nullable|string|max:150',
            'mail_test_recipient' => 'required|email|max:255',
        ], [
            'mail_host.required'           => 'Informe o servidor SMTP.',
            'mail_test_recipient.required' => 'Informe para qual e-mail enviar o teste.',
            'mail_test_recipient.email'    => 'O destinatário do teste não é um e-mail válido.',
            'mail_from_address.email'      => 'O e-mail do remetente não é válido.',
        ]);

        if ($data->fails()) {
            return response()->json(['ok' => false, 'message' => $data->errors()->first()], 422);
        }

        try {
            MailSettings::sendTest($this->mailEnv($request), $request->input('mail_test_recipient'));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'O servidor recusou o envio: ' . $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => 'E-mail de teste enviado. Confira a caixa de entrada e o spam.']);
    }

    /**
     * Processa a instalação do sistema.
     *
     * Somente em banco vazio. A instalação é marcada depois de persistir as configurações.
     */
    public function executarInstalacao(Request $request)
    {
        // Evita timeout durante as migrações em servidores lentos (HostGator, etc.)
        @set_time_limit(300);

        if ($this->isInstalled()) {
            return redirect(url('admin'));
        }

        $request->validate([
            'db_host'           => 'required|string|regex:/^[a-zA-Z0-9.:-]+$/',
            'db_port'           => 'required|integer|min:1|max:65535',
            'db_database'       => 'required|string|max:64|regex:/^[a-zA-Z0-9_-]+$/',
            'db_username'       => 'required|string',
            'mail_host'         => 'nullable|string|max:255',
            'mail_port'         => 'nullable|integer|min:1|max:65535',
            'mail_username'     => 'nullable|string|max:255',
            'mail_password'     => 'nullable|string|max:255',
            'mail_encryption'   => 'nullable|string|in:auto,ssl,tls',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name'    => 'nullable|string|max:150',
        ]);

        $lock = fopen(storage_path('app/install.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB) || $this->isInstalled()) {
            return response('Outra instalação já foi iniciada.', 409);
        }

        // 1. Testa conexão MySQL e cria o banco se não existir
        try {
            $dsn = "mysql:host={$request->db_host};port={$request->db_port}";
            $pdo = new PDO($dsn, $request->db_username, $request->db_password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $dbName = $request->db_database;
            $stmt = $pdo->prepare(
                'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?'
            );
            $stmt->execute([$dbName]);

            if (! $stmt->fetch()) {
                $safeName = '`' . str_replace('`', '``', $dbName) . '`';
                $pdo->exec("CREATE DATABASE {$safeName} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }
        } catch (\Throwable $e) {
            // 1044: o usuário MySQL não pode criar bancos (padrão em cPanel/HostGator)
            if (($e instanceof \PDOException) && (int) ($e->errorInfo[1] ?? 0) === 1044) {
                return response(
                    '<h1>Banco de dados não encontrado</h1>'
                    . '<p>O banco <strong>' . e($request->db_database) . '</strong> não existe e este usuário MySQL não tem permissão para criá-lo '
                    . '(comum em hospedagens cPanel).</p>'
                    . '<p>Crie o banco em <strong>cPanel → Bancos de dados MySQL</strong>, adicione o usuário a ele com <em>Todos os privilégios</em> '
                    . 'e tente a instalação novamente.</p>'
                    . '<p><a href="javascript:history.back()">Voltar</a></p>',
                    422
                );
            }

            return response('Falha ao conectar ao MySQL. Confira as credenciais e permissões.', 422);
        }

        // 2. Reconfigura a conexão do banco em runtime (sem tocar no .env ainda!)
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host'     => $request->db_host,
            'database.connections.mysql.port'     => $request->db_port,
            'database.connections.mysql.database' => $request->db_database,
            'database.connections.mysql.username' => $request->db_username,
            'database.connections.mysql.password' => $request->db_password ?? '',
        ]);
        DB::purge('mysql');
        try {
            if (DB::selectOne('SHOW TABLES')) {
                return response('O banco já contém tabelas. Use um banco vazio ou recupere a instalação existente.', 409);
            }
            if (Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]) !== 0) {
                throw new \RuntimeException('Migração incompleta.');
            }
            $password = bin2hex(random_bytes(12));

            // 4. Cria o usuário Administrador (automático)
            $admin = User::create([
                'name'      => 'Administrador Gaspar',
                'email'     => 'admin@gaspar.com',
                'password'  => Hash::make($password),
                'user_role' => UserRoleEnum::ADMIN,
            ]);

            // Vincula os status de sistema ao administrador
            try {
                DB::table('process_statuses')->whereNull('created_by')->update(['created_by' => $admin->id]);
            } catch (\Throwable $t) {
                // Silencioso
            }

            // Na entrada versionada pelo navegador os anexos saem da própria entrada e o link é proibido.
            if (BrowserInstallation::home() === null) {
                // O modo versionado com link current depende dele para preservar os anexos.
                try {
                    Artisan::call('storage:link');
                } catch (\Exception $e) {
                    if (is_file(base_path('.managed'))) {
                        throw $e;
                    }
                }
                if (is_file(base_path('.managed')) && realpath(public_path('storage')) !== storage_path('app/public')) {
                    throw new \RuntimeException('Link dos anexos indisponível.');
                }
            }
        } catch (\Throwable $e) {
            report($e);
            return response('A instalação foi interrompida. Preserve o banco e verifique o log antes de continuar.', 500);
        }

        $mail = $this->mailEnv($request);
        $envData = [
            'APP_NAME'          => 'Gaspar',
            'APP_URL'           => url('/'),
            'DB_CONNECTION'     => 'mysql',
            'DB_HOST'           => $request->db_host,
            'DB_PORT'           => $request->db_port,
            'DB_DATABASE'       => $request->db_database,
            'DB_USERNAME'       => $request->db_username,
            'DB_PASSWORD'       => $request->db_password ?? '',
            'SESSION_DRIVER'    => 'database',
            'CACHE_STORE'       => 'database',
            'QUEUE_CONNECTION'  => 'sync',
            ...$mail,
        ];

        if (! EnvFile::update($envData)
            || Artisan::call('config:clear') !== 0
            || file_put_contents(app()->environmentPath().'/.managed-installed', 'installed') === false
            || file_put_contents($this->getInstalledFilePath(), now()->toIso8601String()) === false) {
            return response('Erro ao salvar a instalação. Preserve o banco e restaure a configuração.', 500);
        }

        // A senha só aparece agora. Se o registro falhar, a entrada o completa no próximo acesso.
        if (BrowserInstallation::home() !== null) {
            try {
                BrowserInstallation::enrollFresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->view('instalado', [
            'admin_name'        => 'Administrador Gaspar',
            'admin_email'       => 'admin@gaspar.com',
            'admin_password'    => $password,
            'mail_host'         => $mail['MAIL_HOST'],
            'mail_port'         => $mail['MAIL_PORT'],
            'mail_from_address' => $mail['MAIL_FROM_ADDRESS'],
            'mail_from_name'    => $mail['MAIL_FROM_NAME'],
        ]);
    }

    /**
     * Processa a desinstalação completa do sistema.
     *
     * 1. Apaga todas as tabelas do banco (db:wipe)
     * 2. Tenta excluir o banco de dados inteiro do servidor (DROP DATABASE)
     * 3. Remove a trava de instalação e o .env
     * 4. Apaga recursivamente todos os arquivos e a própria pasta do projeto no servidor
     */
    public function executarDesinstalacao(Request $request)
    {
        $home = BrowserInstallation::home();
        abort_unless(self::uninstallAvailable($home, is_file(base_path('.managed'))), 409, 'Instalações versionadas com link exigem remoção manual.');
        @set_time_limit(300);
        @ignore_user_abort(true);

        if (! $this->isInstalled()) {
            return redirect()->route('instalar');
        }

        if (! auth()->check() || ! auth()->user()->isAdmin()) {
            abort(403, 'Apenas administradores autenticados podem executar a desinstalação.');
        }

        // Instalação versionada pelo navegador: confere o alvo e levanta tudo o que será removido antes de apagar qualquer coisa.
        $plan = null;
        if ($home !== null) {
            try {
                $plan = BrowserUninstall::plan($home);
            } catch (\RuntimeException $e) {
                abort(409, $e->getMessage());
            }
        }

        // Autorização de uso único: digitar a URL sem passar pelo assistente não desinstala nada
        $authorization = $request->session()->pull(self::UNINSTALL_AUTHORIZATION_KEY);
        $request->session()->save();

        if (
            ($authorization['user_id'] ?? null) !== auth()->id()
            || ($authorization['expires_at'] ?? 0) < now()->getTimestamp()
        ) {
            abort(403, 'Use o botão "Desinstalar sistema" no Painel de Controle.');
        }

        // Captura os dados de conexão antes de alterar configs ou remover o .env
        $dbHost = config('database.connections.mysql.host') ?: env('DB_HOST', '127.0.0.1');
        $dbPort = config('database.connections.mysql.port') ?: env('DB_PORT', '3306');
        $dbName = config('database.connections.mysql.database') ?: env('DB_DATABASE');
        $dbUser = config('database.connections.mysql.username') ?: env('DB_USERNAME');
        $dbPass = config('database.connections.mysql.password') ?? env('DB_PASSWORD', '');

        $dbWiped = false;
        $dbDropped = false;

        try {
            // Muda sessão, cache e log para memória/null em runtime para que o Laravel
            // não tente gravar no banco nem em storage/ no encerramento do request.
            config([
                'session.driver'  => 'array',
                'cache.default'   => 'array',
                'logging.default' => 'null',
            ]);
            app('session')->forgetDrivers();

            // 1. Apaga todas as tabelas do banco
            Artisan::call('db:wipe', ['--force' => true]);
            $dbWiped = true;
        } catch (\Throwable $e) {
            // Prossegue mesmo se db:wipe falhar
        }

        // 2. Instalação versionada: esvazia ou exclui todos os bancos já usados, inclusive os de versões anteriores
        $dbResults = [];
        if ($plan !== null && config('database.default') === 'mysql') {
            DB::disconnect('mysql');
            $dbResults = BrowserUninstall::wipe($plan['databases']);
            $statuses = array_column($dbResults, 'status');
            $dbWiped = $dbResults !== [] && ! in_array('failed', $statuses, true);
            $dbDropped = $dbWiped && array_diff($statuses, ['dropped', 'missing']) === [];
        }

        // Tenta excluir o banco de dados inteiro (DROP DATABASE)
        if ($plan === null && ! empty($dbName) && ! empty($dbHost) && ! empty($dbUser) && config('database.default') === 'mysql') {
            try {
                DB::disconnect('mysql');
                $dsn = "mysql:host={$dbHost};port={$dbPort}";
                $pdo = new PDO($dsn, $dbUser, $dbPass);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                $safeName = '`' . str_replace('`', '``', $dbName) . '`';
                $pdo->exec("DROP DATABASE IF EXISTS {$safeName}");
                $dbDropped = true;
            } catch (\Throwable $e) {
                // Em hospedagens compartilhadas onde o usuário MySQL não tem permissão global de DROP DATABASE,
                // o db:wipe já garantiu a exclusão de todas as tabelas.
            }
        }

        // Define o diretório raiz que será limpo (em testes unitários, exige config explícito para nunca apagar o repo local)
        $targetDir = config('app.uninstall_root_path');
        if ($targetDir === null && ! app()->runningUnitTests()) {
            $targetDir = base_path();
        }
        if ($plan !== null) {
            // A raiz da instalação, não a pasta da versão ativa: leva junto .gaspar, versões e backups.
            $targetDir = $plan['home'];
            BrowserUninstall::removeEntries($plan['entries']['remove']);
        }

        // 3. Remove a trava de instalação e o .env imediatamente
        $installedFile = $this->getInstalledFilePath();
        if (file_exists($installedFile)) {
            @unlink($installedFile);
        }

        if (is_string($targetDir) && $targetDir !== '') {
            $envPath = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env';
            if (file_exists($envPath)) {
                @unlink($envPath);
            }
        }

        // 4. Agenda a exclusão completa da pasta do projeto para o final do ciclo de vida do PHP,
        // após a resposta HTTP já ter sido enviada ao navegador e sem depender do autoloader do Composer.
        if (is_string($targetDir) && $targetDir !== '' && is_dir($targetDir)) {
            $realTargetDir = realpath($targetDir) ?: $targetDir;

            if (app()->runningUnitTests()) {
                self::purgeInstallation($realTargetDir);
            } else {
                register_shutdown_function(static function () use ($realTargetDir) {
                    if (function_exists('fastcgi_finish_request')) {
                        @fastcgi_finish_request();
                    }

                    self::purgeInstallation($realTargetDir);
                });
            }
        }

        // Renderiza a página final estática antes que os arquivos sejam removidos no shutdown
        $extra = $plan === null ? [] : [
            'databases' => $dbResults,
            'entries_removed' => $plan['entries']['remove'],
            'entries_kept' => $plan['entries']['keep'],
        ];

        return response($this->renderUninstalledHtml($dbName, $dbDropped, $dbWiped, $extra), 200)
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * Remove o pacote gaspar.zip (ao lado da pasta extraída) e a pasta do projeto.
     * Faz várias passadas porque o PHP/servidor pode recriar arquivos em storage/
     * (logs, sessões, views) enquanto a exclusão ainda está em andamento.
     */
    public static function purgeInstallation(string $dir): void
    {
        $parent = dirname($dir);
        foreach (@scandir($parent) ?: [] as $name) {
            // gaspar.zip (pacote simples) e gaspar-vX.Y.Z.zip (pacote assinado da Release)
            if (preg_match('/^gaspar(?:-v\d+\.\d+\.\d+)?\.zip$/D', $name) && is_file($parent . DIRECTORY_SEPARATOR . $name)) {
                @chmod($parent . DIRECTORY_SEPARATOR . $name, 0666);
                @unlink($parent . DIRECTORY_SEPARATOR . $name);
            }
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::deleteDirectoryRecursively($dir);
            clearstatcache();

            if (! file_exists($dir)) {
                break;
            }

            usleep(300000);
        }

        // Pasta de apoio criada só para o Gaspar (por exemplo gaspar-novo), se ficou vazia.
        if (! file_exists($dir) && preg_match('/^gaspar/i', basename($parent)) && is_dir($parent)
            && (@scandir($parent) ?: []) === ['.', '..']) {
            @rmdir($parent);
        }
    }

    /**
     * Remove recursivamente todos os arquivos, links simbólicos e subpastas do diretório alvo,
     * além do próprio diretório ao final.
     */
    public static function deleteDirectoryRecursively(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        // Garante permissão de leitura/escrita antes de listar (pastas com permissão restrita)
        @chmod($dir, 0777);

        $items = @scandir($dir);
        if ($items !== false) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                $path = $dir . DIRECTORY_SEPARATOR . $item;

                // Links simbólicos (ex: public/storage) devem ser removidos com unlink sem seguir o alvo
                if (is_link($path) || is_file($path)) {
                    @chmod($path, 0666);
                    @unlink($path);
                } elseif (is_dir($path)) {
                    self::deleteDirectoryRecursively($path);
                }
            }
        }

        @chmod($dir, 0777);
        @rmdir($dir);
    }

    /**
     * Gera o HTML autossuficiente exibido após a desinstalação completa.
     */
    protected function renderUninstalledHtml(?string $dbName, bool $dbDropped, bool $dbWiped, array $extra = []): string
    {
        $versioned = '';
        if ($extra !== []) {
            $labels = ['dropped' => 'excluído', 'emptied' => 'esvaziado', 'missing' => 'já não existia', 'failed' => 'NÃO foi possível limpar'];
            $names = array_map(fn ($db) => '<code>' . e($db['name']) . '</code> (' . ($labels[$db['status']] ?? $db['status']) . ')', $extra['databases'] ?? []);
            if ($names !== []) {
                $versioned .= '<li>✓ Bancos usados pela instalação e pelas versões anteriores: ' . implode(', ', $names) . '.</li>';
            }
            $versioned .= '<li>✓ Versões, backups e histórico de atualizações removidos.</li>';
            foreach ($extra['entries_removed'] ?? [] as $path) {
                $versioned .= '<li>✓ Arquivo de entrada <code>' . e($path) . '</code> removido.</li>';
            }
            foreach ($extra['entries_kept'] ?? [] as $path) {
                $versioned .= '<li>⚠ <code>' . e($path) . '</code> foi mantido porque difere do pacote. Remova manualmente.</li>';
            }
            $versioned .= '<li>⚠ Faltam passos do cPanel: apagar em <strong>Bancos de dados MySQL</strong> os bancos acima (e o usuário, se for exclusivo), '
                . 'remover o cron dos prazos e ajustar a raiz do domínio, que agora aponta para uma pasta que não existe mais.</li>';
        }

        $dbStatusText = $dbDropped
            ? 'Banco de dados <strong>' . e($dbName ?: 'MySQL') . '</strong> excluído completamente do servidor (<code>DROP DATABASE</code>).'
            : ($dbWiped
                ? 'Todas as tabelas e dados do banco <strong>' . e($dbName ?: 'MySQL') . '</strong> foram apagados com sucesso.'
                : 'As configurações de banco de dados foram desconectadas e removidas.');

        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sistema Desinstalado — Gaspar</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #0a0a0f;
            color: #f0f0f5;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
            line-height: 1.6;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #16161f;
            border: 1px solid #2a2a3a;
            border-radius: 16px;
            padding: 2.25rem;
            text-align: center;
        }
        .icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 68px;
            height: 68px;
            border-radius: 50%;
            background: rgba(16, 185, 129, 0.15);
            color: #10b981;
            margin-bottom: 1.25rem;
        }
        .icon svg { width: 34px; height: 34px; fill: currentColor; }
        h1 { font-size: 1.45rem; font-weight: 700; margin-bottom: 0.5rem; color: #10b981; }
        p { color: #9090a8; font-size: 0.92rem; margin-bottom: 1.5rem; }
        .checklist {
            text-align: left;
            list-style: none;
            background: #0f0f17;
            border: 1px solid #2a2a3a;
            border-radius: 12px;
            padding: 1.25rem;
            font-size: 0.88rem;
            color: #d0d0e0;
        }
        .checklist li {
            padding: 0.5rem 0;
            border-bottom: 1px solid #222230;
        }
        .checklist li:last-child { border-bottom: none; }
        code {
            background: rgba(255, 255, 255, 0.08);
            padding: 0.1rem 0.35rem;
            border-radius: 4px;
            font-size: 0.82rem;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">
            <svg viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
        </div>
        <h1>Gaspar Desinstalado com Sucesso</h1>
        <p>O sistema e todos os seus arquivos foram completamente removidos deste servidor.</p>
        <ul class="checklist">
            <li>✓ {$dbStatusText}</li>
            <li>✓ Arquivo <code>.env</code> e credenciais removidos.</li>
            <li>✓ Pasta do projeto e todos os arquivos excluídos do Gerenciador de Arquivos.</li>
            {$versioned}
        </ul>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Converte os campos de e-mail do assistente em variáveis do .env.
     */
    protected function mailEnv(Request $request): array
    {
        return MailSettings::env([
            'host'         => $request->input('mail_host'),
            'port'         => $request->input('mail_port'),
            'security'     => $request->input('mail_encryption'),
            'username'     => $request->input('mail_username'),
            'password'     => $request->input('mail_password'),
            'from_address' => $request->input('mail_from_address'),
            'from_name'    => $request->input('mail_from_name'),
        ]);
    }

    /**
     * Caminho do arquivo de trava de instalação.
     */
    protected function getInstalledFilePath(): string
    {
        return config('app.installed_file_path') ?: storage_path('app/installed.txt');
    }

    /**
     * Verifica se o sistema já está instalado.
     */
    protected function isInstalled(): bool
    {
        return file_exists($this->getInstalledFilePath());
    }
}
