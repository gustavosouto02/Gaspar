<x-filament-panels::page>
    @include('filament.partials.system-tabs')
    @if ($ticket)
        <form method="post" action="/gaspar-progresso" x-init="$nextTick(() => $el.submit())">
            <input type="hidden" name="ticket" value="{{ $ticket }}">
            <x-filament::button type="submit">Acompanhar atualização</x-filament::button>
        </form>
    @endif
    @if ($diagnostics)
        <x-filament::section heading="Diagnóstico desta instalação">
            @foreach ($diagnostics as $item)
                <div class="py-2">
                    <strong>{{ $item['label'] }} · {{ $item['ok'] ? 'Verificado' : 'Revisar' }}</strong>
                    <p class="text-sm">{{ $item['detail'] }}</p>
                </div>
            @endforeach
        </x-filament::section>
    @endif
    @if ($result)
        <p role="status">{{ $result }}</p>
    @endif
    <x-filament::section heading="Versão instalada">
        @if ($version)
            <p class="text-xl font-semibold">{{ $version }}</p>
            <p class="mt-2 text-sm">A consulta ao GitHub ocorre apenas quando você solicita uma verificação, diagnóstico ou instalação.</p>
        @else
            <p>Esta instalação ainda não foi preparada para atualizações assinadas. Consulte o guia de ativação do Gaspar antes de atualizar.</p>
        @endif
    </x-filament::section>
    @if ($plan)
        <x-filament::section heading="Nova versão disponível">
            <p class="font-semibold">{{ $plan['tag'] }} · {{ number_format($plan['package']['size'] / 1024, 1, ',', '.') }} KB</p>
            @if (($plan['latest'] ?? $plan['tag']) !== $plan['tag'])
                <p class="my-2">Esta é uma etapa intermediária para chegar à versão {{ $plan['latest'] }}.
                    Depois de instalar, verifique as atualizações novamente.</p>
            @endif
            @if ($plan['breaking'])
                <p class="mt-2 font-semibold text-danger-600">Esta versão contém mudanças incompatíveis. Faça um ensaio antes da instalação.</p>
            @endif
            <p class="my-2">O Gaspar faz o backup antes da troca. Se houver migrações, as alterações serão testadas em outro banco.
                @if ($plan['needs_database'] ?? false)
                    Prepare um banco vazio no cPanel para esta versão.
                @endif</p>
            <x-filament::link href="https://github.com/{{ config('updates.repository') }}/releases/tag/{{ $plan['tag'] }}" target="_blank">Ler notas da versão</x-filament::link>
        </x-filament::section>
    @endif
    @if ($history)
        <x-filament::section heading="Histórico recente">
            @foreach ($history as $item)
                <p class="py-2 text-sm">{{ $item['time'] }} · {{ $item['from'] }} → {{ $item['to'] }} · {{ $item['status'] }}</p>
            @endforeach
        </x-filament::section>
    @endif
</x-filament-panels::page>
