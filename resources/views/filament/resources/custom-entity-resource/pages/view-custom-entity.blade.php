{{-- Cópia de vendor/filament/filament/resources/views/resources/pages/view-record.blade.php (Filament v3.3.50).
     Alterações: troca de aba no navegador (Alpine, sem requisição), título "Sistematização do processo:" com o botão de edição acima dos relation managers (carregados sem lazy) e seção "Quadro de demandas" (Livewire, só ADMIN) ao final.
     Ao atualizar o Filament, comparar com o original. --}}
<x-filament-panels::page
    @class([
        'fi-resource-view-record-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
        'fi-resource-record-' . $record->getKey(),
    ])
>
    @php
        $relationManagers = $this->systematizationRelationManagers();
        $hasCombinedRelationManagerTabsWithContent = $this->hasCombinedRelationManagerTabsWithContent();
    @endphp

    @if ((! $hasCombinedRelationManagerTabsWithContent) || (! count($relationManagers)))
        @if ($this->hasInfolist())
            {{ $this->infolist }}
        @else
            <div
                wire:key="{{ $this->getId() }}.forms.{{ $this->getFormStatePath() }}"
            >
                {{ $this->form }}
            </div>
        @endif
    @endif

    @if (count($relationManagers))
        <div class="flex flex-col gap-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="fi-section-header-heading text-base font-semibold leading-6 text-gray-950 dark:text-white">
                    Sistematização do processo:
                </h3>

                @if ($this->canEditSystematization())
                    <x-filament::button
                        wire:click="toggleSystematization"
                        :color="$this->editingSystematization ? 'gray' : 'primary'"
                        :icon="$this->editingSystematization ? 'heroicon-o-check' : 'heroicon-o-pencil-square'"
                    >
                        {{ $this->editingSystematization ? 'Concluir edição' : 'Editar sistematização' }}
                    </x-filament::button>
                @endif
            </div>

            @php
                $pageClass = $this->systematizationPageClass();
                $activeManager = strval($this->activeRelationManager ?? ($hasCombinedRelationManagerTabsWithContent ? '' : array_key_first($relationManagers)));
                $classOf = fn ($manager) => $manager instanceof \Filament\Resources\RelationManagers\RelationManagerConfiguration ? $manager->relationManager : $manager;
            @endphp

            {{-- Troca de aba no navegador (sem requisição): todas as abas já vêm montadas e só uma fica visível.
                 O $wire.$set(..., false) só espelha a aba na URL (#[Url] do Filament). --}}
            <div
                x-data="{ tab: @js($activeManager) }"
                class="fi-resource-relation-managers flex flex-col gap-y-6"
            >
                @if (count($relationManagers) > 1 || $hasCombinedRelationManagerTabsWithContent)
                    <x-filament::tabs>
                        @if ($hasCombinedRelationManagerTabsWithContent)
                            <x-filament::tabs.item
                                alpine-active="tab === ''"
                                :icon="$this->getContentTabIcon()"
                                :x-on:click="'tab = \'\'; $wire.$set(\'activeRelationManager\', null, false)'"
                            >
                                {{ $this->getContentTabLabel() }}
                            </x-filament::tabs.item>
                        @endif

                        @foreach ($relationManagers as $tabKey => $manager)
                            @php($class = $classOf($manager))

                            <x-filament::tabs.item
                                :alpine-active="'tab === ' . \Illuminate\Support\Js::from(strval($tabKey))"
                                :badge="$class::getBadge($record, $pageClass)"
                                :badge-color="$class::getBadgeColor($record, $pageClass)"
                                :badge-tooltip="$class::getBadgeTooltip($record, $pageClass)"
                                :icon="$class::getIcon($record, $pageClass)"
                                :icon-position="$class::getIconPosition($record, $pageClass)"
                                :x-on:click="'tab = ' . \Illuminate\Support\Js::from(strval($tabKey)) . '; $wire.$set(\'activeRelationManager\', ' . \Illuminate\Support\Js::from(strval($tabKey)) . ', false)'"
                            >
                                {{ $class::getTitle($record, $pageClass) }}
                            </x-filament::tabs.item>
                        @endforeach
                    </x-filament::tabs>
                @endif

                @foreach ($relationManagers as $tabKey => $manager)
                    @php($class = $classOf($manager))

                    <div
                        wire:key="{{ $this->getId() }}.relation-managers.{{ $tabKey }}"
                        x-show="tab === @js(strval($tabKey))"
                        @if ($activeManager !== strval($tabKey)) x-cloak style="display: none" @endif
                        role="tabpanel"
                        class="flex flex-col gap-y-4"
                    >
                        @livewire(
                            $class,
                            [
                                'ownerRecord' => $record,
                                'pageClass' => $pageClass,
                                ...$class::getDefaultProperties(),
                                ...($manager instanceof \Filament\Resources\RelationManagers\RelationManagerConfiguration ? $manager->getProperties() : []),
                            ],
                            key($class),
                        )
                    </div>
                @endforeach

                @if ($hasCombinedRelationManagerTabsWithContent)
                    <div x-show="tab === ''" @if ($activeManager !== '') x-cloak style="display: none" @endif>
                        @if ($this->hasInfolist())
                            {{ $this->infolist }}
                        @else
                            {{ $this->form }}
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if (auth()->user()?->user_role === \App\Enums\UserRoleEnum::ADMIN)
        @livewire(\App\Livewire\ProcessDemandsKanban::class, ['entityId' => $record->getKey()], key('process-demands-kanban-'.$record->getKey()))
    @endif
</x-filament-panels::page>
