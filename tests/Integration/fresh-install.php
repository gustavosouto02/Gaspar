<?php

// Auxiliar de fresh-install-mysql.sh. Roda na pasta da instalação e usa o MySQL efêmero do laboratório.
use App\Http\Controllers\InstaladorController;
use App\Models\User;
use App\Updates\BrowserInstallation;
use App\Updates\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

$work = getenv('GASPAR_LAB');
if (! $work || getcwd() !== "$work/conta/gaspar-novo/gaspar" || filetype("$work/mysql.sock") !== 'socket') {
    exit(1);
}
$base = require 'bootstrap/hosting.php';
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();

switch ($argv[1]) {
    case 'admin':
        // A senha mostrada ao final do assistente precisa abrir o administrador criado.
        exit(BrowserInstallation::admin('admin@gaspar.com', $argv[2]) ? 0 : 2);
    case 'update':
        $dir = "$work/code/dist/{$argv[2]}";
        $plan = app(Repository::class)->plan($argv[2], BrowserInstallation::key(), $dir);
        file_put_contents("$work/ticket", app(BrowserInstallation::class)->stage($plan, $argv[3] ?? null, $dir));
        exit(0);
    case 'uninstall':
        // Mesmo caminho da rota depois das três confirmações. O apagamento dos arquivos roda ao encerrar o PHP.
        $admin = User::where('email', 'admin@gaspar.com')->firstOrFail();
        auth()->setUser($admin);
        $session = app('session')->driver('array');
        $session->put(InstaladorController::UNINSTALL_AUTHORIZATION_KEY, [
            'user_id' => $admin->id, 'expires_at' => now()->addMinute()->getTimestamp(),
        ]);
        $request = Request::create('/desinstalar/executar');
        $request->setLaravelSession($session);
        $response = (new InstaladorController)->executarDesinstalacao($request);
        file_put_contents("$work/uninstall.html", $response->getContent());
        exit($response->status() === 200 ? 0 : 3);
}
exit(4);
