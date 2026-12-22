<div x-data="{ copiado: false }" class="space-y-3">
    <p class="text-sm text-gray-600 dark:text-gray-400">
        Envie esta mensagem ao usuário. No primeiro acesso ele será obrigado a definir a própria senha.
        A senha provisória não será exibida novamente.
    </p>

    <textarea x-ref="mensagem" readonly rows="9"
        class="w-full rounded-lg border-gray-300 bg-gray-50 font-mono text-sm dark:border-white/10 dark:bg-white/5"
        >{{ $message }}</textarea>

    <x-filament::button type="button" color="gray" icon="heroicon-o-clipboard"
        x-on:click="navigator.clipboard.writeText($refs.mensagem.value); copiado = true; setTimeout(() => copiado = false, 2000)">
        <span x-show="!copiado">Copiar mensagem</span>
        <span x-show="copiado" x-cloak>Copiado!</span>
    </x-filament::button>
</div>
