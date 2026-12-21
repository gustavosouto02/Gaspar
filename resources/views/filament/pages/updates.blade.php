<x-filament-panels::page>
    <x-filament::section heading="Versão instalada">
        @if ($version)
            <p class="text-xl font-semibold">{{ $version }}</p>
            <p class="mt-2 text-sm">A consulta ao GitHub ocorre apenas ao verificar ou instalar uma versão.</p>
        @else
            <p>Esta instalação ainda não foi preparada para atualizações assinadas. Consulte o guia de ativação do Gaspar antes de atualizar.</p>
        @endif
    </x-filament::section>
    @if ($plan)
        <x-filament::section heading="Nova versão disponível">
            <p class="font-semibold">{{ $plan['tag'] }} · {{ number_format($plan['package']['size'] / 1024, 1, ',', '.') }} KB</p>
            @if ($plan['breaking'])
                <p class="mt-2 font-semibold text-danger-600">Esta versão contém mudanças incompatíveis. Faça um ensaio antes da instalação.</p>
            @endif
            <p class="my-2">O Gaspar cria um backup e valida o banco em uma cópia antes da troca.</p>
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
