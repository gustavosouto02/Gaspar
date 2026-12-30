@php
    $abas = [
        'Manual' => [url('admin/leiame'), request()->routeIs(\App\Filament\Pages\Leiame::getRouteName())],
        'E-mail' => [\App\Filament\Pages\MailConfiguration::getUrl(), request()->routeIs(\App\Filament\Pages\MailConfiguration::getRouteName())],
        'Atualizações' => [\App\Filament\Pages\Updates::getUrl(), request()->routeIs(\App\Filament\Pages\Updates::getRouteName())],
    ];
@endphp
<x-filament::tabs label="Sistema">
    @foreach ($abas as $nome => [$href, $ativa])
        <x-filament::tabs.item tag="a" :href="$href" :active="$ativa">{{ $nome }}</x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
