@props([
    'demand',
    'href',
    // Texto do processo ao lado do código (null = não mostra)
    'entityName' => null,
    // Responsável(is) já formatado(s) (null = não mostra)
    'responsibles' => null,
    // Widget do painel: prazo passado marca atraso mesmo em situação final (inclusive Concluída, que ali
    // aguarda avaliação); o quadro do processo mantém o padrão e não marca (comportamento anterior à extração)
    'finishedCanBeOverdue' => false,
])

@php
    use App\Enums\DemandPriorityEnum;
    use App\Enums\DemandStatusEnum;

    // Demanda concluída, encerrada, avaliada ou cancelada não está mais "atrasada": o prazo deixou de valer
    $finished = in_array($demand->status, [
        DemandStatusEnum::COMPLETED,
        DemandStatusEnum::CLOSED,
        DemandStatusEnum::EVALUATED,
        DemandStatusEnum::CANCELED,
    ], true);
    $slaOverdue = (bool) $demand->deadline?->isPast() && ($finishedCanBeOverdue || ! $finished);
@endphp

<a href="{{ $href }}"
   {{ $attributes->class(['gaspar-postit']) }}>
    <div class="flex items-start justify-between gap-2">
        <span class="gaspar-postit__title">
            {{ \Illuminate\Support\Str::limit($demand->title, 80) }}
        </span>

        @if ($demand->priority instanceof DemandPriorityEnum)
            <x-filament::badge size="sm" :color="$demand->priority->filamentColor()">
                {{ $demand->priority->label() }}
            </x-filament::badge>
        @endif
    </div>

    {{ $notice ?? '' }}

    <span class="gaspar-postit__meta">
        {{ $demand->code ?? '#' . strtoupper(substr($demand->id, 0, 8)) }}@if ($entityName !== null) · {{ $entityName }}@endif
    </span>

    @if ($demand->parent)
        <span class="gaspar-postit__meta">
            <x-heroicon-o-arrow-turn-left-up class="h-4 w-4 shrink-0" />
            {{ \Illuminate\Support\Str::limit($demand->parent->title, 40) }}
        </span>
    @endif

    @if ($responsibles)
        <span class="gaspar-postit__meta">
            <x-heroicon-o-user class="h-4 w-4 shrink-0" />
            {{ \Illuminate\Support\Str::limit($responsibles, 40) }}
        </span>
    @endif

    <div class="flex items-center justify-between gap-2 text-xs">
        @if ($demand->deadline)
            <span @class([
                'gaspar-postit__meta',
                'gaspar-postit__late' => $slaOverdue,
            ])>
                <x-dynamic-component
                    :component="$slaOverdue ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-calendar'"
                    class="h-4 w-4 shrink-0" />
                {{ $demand->deadline->format('d/m/Y') }}
            </span>
        @else
            <span></span>
        @endif

        <span class="gaspar-postit__meta">
            {{ $demand->updated_at?->diffForHumans() }}
        </span>
    </div>
</a>
