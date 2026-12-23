<?php
$nonce = base64_encode(random_bytes(18));
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; connect-src 'self'; style-src 'unsafe-inline'; script-src 'nonce-$nonce'; frame-ancestors 'none'; base-uri 'none'");
?>
<!doctype html>
<html lang="pt-BR"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gaspar | Atualização</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f5f9;color:#192c41;font:16px/1.5 system-ui,sans-serif}
main{max-width:560px;margin:8vh auto;background:white;padding:clamp(22px,5vw,38px);border-radius:20px;box-shadow:0 8px 40px #1b385214}
strong{letter-spacing:.15em;color:#087365}h1{font-size:1.45rem;line-height:1.3}p{color:#465973}
progress,button,a{width:100%;accent-color:#087365}
button,a{background:#172f4a;color:white;border:none;font:inherit;border-radius:9px;padding:13px;text-decoration:none}
a:not([hidden]){display:block;text-align:center}
</style></head><body>
<main>
<strong>GASPAR</strong>
<h1 id="step" aria-live="polite">Preparando a atualização</h1>
<progress aria-label="Etapas concluídas" id="bar" max="100" value="0"></progress>
<p id="note">Mantenha esta aba aberta. O Gaspar pausa os acessos durante a cópia e a verificação dos dados.</p>
<button hidden id="retry">Retomar</button>
<a hidden id="back" href="/">Abrir o Gaspar</a>
<noscript>Ative o JavaScript para continuar a atualização.</noscript>
</main>
<script nonce="<?= $nonce ?>">
const step = document.getElementById('step'), bar = document.getElementById('bar')
const note = document.getElementById('note'), retry = document.getElementById('retry'), back = document.getElementById('back')
const key = 'gaspar-progress'
let ticket = <?= json_encode($ticket, JSON_HEX_TAG) ?>;
try {
    if (ticket) sessionStorage.setItem(key, ticket)
    else ticket = sessionStorage.getItem(key)
} catch {}
history.replaceState(null, '', '/gaspar-progresso')
function finish(title, text) {
    try { sessionStorage.removeItem(key) } catch {}
    step.textContent = title
    note.textContent = text
    back.hidden = false
}
async function advance() {
    retry.hidden = true
    if (!ticket) return finish('Volte à aba original', 'Se a operação tiver expirado, confira o histórico antes de tentar novamente.')
    try {
        const response = await fetch('/gaspar-etapa', {method:'POST', body:new URLSearchParams({ticket}), cache:'no-store'})
        if (response.status === 403) return finish('Operação encerrada', 'Confira a versão ativa e o histórico antes de iniciar outra operação.')
        if ([409,503].includes(response.status)) {
            step.textContent = 'Aguardando a liberação dos acessos'
            return setTimeout(advance, 1500)
        }
        const data = await response.json()
        if (data.error) return finish('Atualização interrompida', data.error)
        if (!response.ok || !data.label) throw new Error()
        if (data.compact && !data.done) {
            bar.removeAttribute('value')
            note.textContent = 'Compactando somente o código de uma versão antiga. O Gaspar continua disponível.'
        } else bar.value = data.percent ?? 100
        step.textContent = data.label
        if (data.done) return finish(data.label, data.compact ? 'Os dados, anexos e backups foram preservados.' : 'Confira seus dados e anexos. Para verificar outras versões, abra Administração → Atualizações.')
        setTimeout(advance, 100)
    } catch {
        step.textContent = 'A conexão foi interrompida'
        note.textContent = 'Retome nesta aba em até três minutos. Se o prazo passar, confira a versão e o histórico antes de repetir.'
        retry.hidden = false
    }
}
retry.onclick = advance
advance()
</script></body></html>
