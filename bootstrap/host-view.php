<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gaspar | Preparar instalação</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f5f9;color:#192c41;font:16px/1.5 system-ui,sans-serif}
main{max-width:580px;margin:4vh auto;background:white;padding:clamp(20px,5vw,38px);border-radius:20px;box-shadow:0 8px 40px #1b385214}
header{display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #dbe4ee;padding-bottom:18px}
strong{letter-spacing:.13em}b{color:#1c5673;background:#ecf7fa;padding:4px 10px;border-radius:8px}
h1{font-size:1.5rem;line-height:1.2;margin:24px 0 12px}p{color:#465973}label{display:block;font-weight:600;margin:15px 0 6px}
input:not([type=checkbox]){display:block;width:100%;border:1px solid #abbccc;border-radius:9px;padding:10px;font:inherit}
button,a{display:block;text-align:center;width:100%;background:#172f4a;color:white;border:none;font:inherit;font-weight:650;border-radius:9px;padding:13px;text-decoration:none;cursor:pointer}
button{margin-top:20px}small{display:block;color:#51657b;margin:5px 0}.notice{padding:14px;border-left:4px solid #df870f;background:#fff7e6;color:#744709}.confirm{font-weight:400;font-size:.94rem}
</style></head>
<body><main>
<header><strong>GASPAR</strong><b><?= htmlspecialchars($version) ?></b></header>
<?php if ($success): ?>
<h1>Versão ativada</h1>
<p>Entre com sua conta habitual. Confira os cadastros, os anexos e as permissões antes de liberar o acesso da equipe.</p>
<p>Para verificar outras versões, abra Administração → Atualizações.</p>
<a href="/admin/login">Acessar o Gaspar</a>
<?php elseif ($pending): ?>
<h1>Atualização interrompida</h1>
<p class="notice"><?= htmlspecialchars($error) ?></p>
<a href="/admin/atualizacoes">Voltar ao painel</a>
<?php else: ?>
<h1>Preparar o Gaspar existente</h1>
<p>Use a conta de administrador do Gaspar. Seus dados e anexos serão conferidos antes da ativação.</p>
<?php if ($error): ?><p class="notice" role="alert"><?= htmlspecialchars($error) ?></p><?php endif ?>
<form method="post" action="/" autocomplete="off">
<input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
<label for="email">E-mail do administrador</label><input type="email" id="email" name="email" required autocomplete="username">
<label for="password">Senha do Gaspar</label><input type="password" name="password" id="password" required autocomplete="current-password">
<?php if ($needsDatabase): ?>
<label for="database">Nome do banco vazio para a nova versão</label>
<input type="text" id="database" name="database" maxlength="64" required pattern="[a-zA-Z0-9_\-]+">
<small>O banco precisa de mudanças. No cPanel, crie um banco vazio e adicione o mesmo usuário MySQL com todos os privilégios. Cole o nome completo, incluindo o prefixo. O banco antigo será mantido.</small>
<?php endif ?>
<label class="confirm"><input type="checkbox" name="backup" value="1" required> Salvei uma cópia do banco e dos arquivos, copiei os anexos e pausei os acessos e as tarefas do site anterior.</label>
<button>Conferir e ativar</button>
<small>Aguarde a conclusão sem fechar a página.</small>
</form>
<?php endif ?>
</main></body></html>
