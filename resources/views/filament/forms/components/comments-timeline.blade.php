@php
    $record = $getRecord();
    $livewire = $getLivewire();
    $editingCommentId = $livewire->editingCommentId ?? null;
    $currentUser = auth()->user();
    $comments = method_exists($livewire, 'timelineComments') ? $livewire->timelineComments() : collect();
@endphp

<div class="space-y-4">
    @if($comments->isEmpty())
        <div class="text-sm text-gray-500 italic">Nenhum comentário registrado ainda.</div>
    @else
        <div style="max-height: 320px; overflow-y: auto; display: flex; flex-direction: column; gap: 0.75rem; padding-right: 0.25rem;">
            @foreach($comments as $comment)
                @php
                    $canEdit = $comment->canBeEditedBy($currentUser, $record);
                    $isEditing = $canEdit && $editingCommentId === (string) $comment->id;
                @endphp
                <div
                    wire:key="timeline-comment-{{ $comment->id }}"
                    class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5"
                >
                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 dark:text-gray-400">
                        <span>{{ $comment->user?->name ?? 'Sistema' }}</span>
                        @if($comment->user?->processRole)
                            <span class="inline-flex items-center rounded-md bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-700/10 dark:bg-primary-400/10 dark:text-primary-400 dark:ring-primary-400/30">
                                {{ $comment->user->processRole->name }}
                            </span>
                        @endif
                    </div>

                    @if($isEditing)
                        <div class="mt-2 space-y-2">
                            <textarea
                                wire:model="editingCommentText"
                                class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"
                                rows="3"
                                placeholder="Edite seu comentário..."
                            ></textarea>
                            <div class="flex items-center gap-2">
                                <x-filament::button
                                    wire:click="saveEditedComment"
                                    type="button"
                                    color="primary"
                                    size="xs"
                                    icon="heroicon-o-check"
                                >
                                    Salvar edição
                                </x-filament::button>
                                <x-filament::button
                                    wire:click="cancelEditingComment"
                                    type="button"
                                    color="gray"
                                    size="xs"
                                >
                                    Cancelar
                                </x-filament::button>
                            </div>
                        </div>
                    @else
                        <div class="mt-1 flex flex-wrap items-start gap-3">
                            <div class="text-sm text-gray-950 dark:text-white" style="line-height: 1.5; word-break: break-word;">
                                {!! nl2br(e($comment->commentText())) !!}
                            </div>

                            @if($canEdit)
                                <span style="flex-shrink: 0; padding-top: 1px;">
                                    <x-filament::link
                                        wire:click="startEditingComment('{{ $comment->id }}')"
                                        tag="button"
                                        type="button"
                                        size="xs"
                                        color="primary"
                                        icon="heroicon-m-pencil-square"
                                    >
                                        Editar
                                    </x-filament::link>
                                </span>
                            @endif
                        </div>
                    @endif

                    <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                        <time>{{ $comment->created_at?->format('d/m/Y \à\s H:i') ?? '—' }}</time>

                        @if($comment->isEdited())
                            <span aria-hidden="true">·</span>
                            <span
                                class="italic"
                                title="Editado em {{ $comment->edited_at->format('d/m/Y \à\s H:i') }}"
                            >
                                (mensagem editada em {{ $comment->edited_at->format('d/m/Y \à\s H:i') }})
                            </span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($record)
        <div class="pt-4 border-t border-gray-200 dark:border-white/10">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Novo comentário</label>
            <textarea wire:model="new_treatment" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500" rows="3" placeholder="Escreva aqui seu comentário..."></textarea>
            <div class="mt-2 flex justify-end">
                <x-filament::button wire:click="addTreatment" type="button" color="primary" icon="heroicon-m-paper-airplane">
                    Registrar comentário
                </x-filament::button>
            </div>
        </div>
    @endif
</div>
