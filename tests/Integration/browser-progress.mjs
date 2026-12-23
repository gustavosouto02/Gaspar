// Testa a saída do PHP, inclusive quando a página é recarregada sem o formulário.
import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { runInNewContext } from 'node:vm'

const ticket = 'c'.repeat(64)
const storage = new Map()
const inputs = []
const timers = []
let elements
let attempt = 0
function render(initial) {
    const html = execFileSync('php', ['-r', '$ticket=$argv[1]; require "bootstrap/browser-progress.php";', initial], {encoding:'utf8'})
    const script = html.match(/<script nonce="[^"]+">([\s\S]*?)<\/script>/)[1]
    elements = Object.fromEntries(['note', 'step', 'bar', 'retry', 'back'].map(id => [id, {hidden:true}]))
    return runInNewContext(script, {
        document: {getElementById: id => elements[id]},
        history: {replaceState: (_, __, url) => assert.equal(url, '/gaspar-progresso')},
        sessionStorage: {
            getItem: key => storage.get(key),
            setItem: (key, value) => storage.set(key, value),
            removeItem: key => storage.delete(key),
        },
        URLSearchParams,
        setTimeout: fn => timers.push(fn),
        fetch: async (url, options) => {
            inputs.push([url, options.method, options.body.get('ticket')])
            attempt++
            if (attempt === 1) return {status:409}
            if (attempt === 2) throw new Error('conexão indisponível')
            return {status:200, ok:true, json: async () => attempt === 3
                ? {done:false, percent:60, label:'Conferindo os dados'}
                : {done:true, percent:100, label:'Versão ativada'}}
        },
    })
}

await render(ticket)
assert.equal(timers.length, 1)
await timers.shift()()
assert.equal(elements.retry.hidden, false)
await elements.retry.onclick()
assert.equal(elements.bar.value, 60)
assert.equal(storage.size, 1)
timers.length = 0
await render('')
assert.equal(elements.bar.value, 100)
assert.equal(elements.back.hidden, false)
assert.equal(elements.step.textContent, 'Versão ativada')
assert.equal(storage.size, 0)
assert.equal(timers.length, 0)
assert.deepEqual(inputs, Array(4).fill(['/gaspar-etapa', 'POST', ticket]))
console.log('OK — página renderizada, espera, retomada, recarga e conclusão.')
