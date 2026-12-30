<x-filament-panels::page>
    @include('filament.partials.system-tabs')
    <div class="flex gap-2">
        <x-filament::button tag="a" :href="url('admin/leiame')" :color="$documento === 'leiame' ? 'primary' : 'gray'" size="sm">
            Manual (LEIAME)
        </x-filament::button>
        <x-filament::button tag="a" :href="url('admin/leiame').'?documento=hostgator'" :color="$documento === 'hostgator' ? 'primary' : 'gray'" size="sm">
            Guia do cPanel (HostGator)
        </x-filament::button>
    </div>

    @if ($html = $this->conteudo())
        <iframe
            title="Manual do Gaspar"
            srcdoc="{{ $html }}"
            sandbox="allow-same-origin allow-top-navigation-by-user-activation"
            class="w-full rounded-lg border border-gray-200 bg-white dark:border-white/10"
            style="height: 78vh"
        ></iframe>
    @else
        <x-filament::section>
            Este pacote não trouxe o arquivo do manual. Ele fica na raiz da pasta do Gaspar, ao lado de <code>artisan</code>.
        </x-filament::section>
    @endif
</x-filament-panels::page>
