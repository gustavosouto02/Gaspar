@php
    $record = $getRecord();
    $livewire = $getLivewire();
    $editingCommentId = $livewire->editingCommentId ?? null;
    $currentUser = auth()->user();
    $comments = method_exists($livewire, 'timelineComments') ? $livewire->timelineComments() : collect();
    $mentionUsers = method_exists($livewire, 'mentionableUsers') ? $livewire->mentionableUsers() : collect();
    $mentionOptions = $mentionUsers->map(fn ($u) => [
        'id' => (string) $u->id,
        'name' => $u->name,
        'role' => $u->processRole?->name,
    ])->values()->all();
@endphp

<div
    class="space-y-4"
    x-data="{
        mentionUsers: @js($mentionOptions),
        makeMentionBox() {
            const self = this;
            return {
                open: false,
                query: '',
                mentionStart: -1,
                activeIndex: 0,
                normalize(str) {
                    return (str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                },
                get filtered() {
                    const q = this.normalize(this.query);
                    return self.mentionUsers
                        .filter((u) => !q || this.normalize(u.name).includes(q))
                        .slice(0, 8);
                },
                onInput(el) {
                    const pos = el.selectionStart ?? el.value.length;
                    const before = el.value.slice(0, pos);
                    const match = before.match(/(?:^|\s)@([^\n@]*)$/);
                    if (!match) {
                        this.open = false;
                        return;
                    }
                    this.mentionStart = before.lastIndexOf('@');
                    this.query = match[1];
                    this.activeIndex = 0;
                    this.open = this.filtered.length > 0;
                },
                onKeydown(e, el) {
                    if (!this.open || this.filtered.length === 0) {
                        return;
                    }
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        this.activeIndex = (this.activeIndex + 1) % this.filtered.length;
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        this.activeIndex = (this.activeIndex - 1 + this.filtered.length) % this.filtered.length;
                    } else if (e.key === 'Enter' || e.key === 'Tab') {
                        e.preventDefault();
                        this.select(this.filtered[this.activeIndex], el);
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        this.open = false;
                    }
                },
                select(user, el) {
                    if (!user || this.mentionStart < 0) {
                        return;
                    }
                    const end = el.selectionStart ?? el.value.length;
                    const inserted = '@' + user.name + ' ';
                    const nextValue = el.value.slice(0, this.mentionStart) + inserted + el.value.slice(end);
                    const nextPos = this.mentionStart + inserted.length;
                    el.value = nextValue;
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    this.open = false;
                    this.mentionStart = -1;
                    this.$nextTick(() => {
                        el.focus();
                        el.setSelectionRange(nextPos, nextPos);
                    });
                },
            };
        },
    }"
>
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
                        <div class="mt-2 space-y-2" x-data="makeMentionBox()" @click.outside="open = false">
                            <textarea
                                x-ref="input"
                                wire:model="editingCommentText"
                                x-on:input="onInput($el)"
                                x-on:click="onInput($el)"
                                x-on:keydown="onKeydown($event, $el)"
                                class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"
                                rows="3"
                                placeholder="Edite seu comentário... (use @ para marcar)"
                            ></textarea>

                            <div
                                x-show="open"
                                x-cloak
                                class="rounded-lg border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900"
                                style="max-height: 160px; overflow-y: auto;"
                            >
                                <template x-for="(user, idx) in filtered" :key="user.id">
                                    <button
                                        type="button"
                                        x-on:mousedown.prevent="select(user, $refs.input)"
                                        x-on:mouseenter="activeIndex = idx"
                                        class="flex w-full items-center justify-between px-3 py-2 text-left text-sm text-gray-900 dark:text-white"
                                        x-bind:style="activeIndex === idx ? 'background-color: rgba(var(--primary-500), 0.14);' : ''"
                                    >
                                        <span class="font-medium" x-text="'@' + user.name"></span>
                                        <span x-show="user.role" class="text-xs text-gray-500 dark:text-gray-400" x-text="user.role"></span>
                                    </button>
                                </template>
                            </div>

                            <div class="flex items-center gap-2">
                                <x-filament::button
                                    wire:click="saveEditedComment"
                                    x-on:click="open = false"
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
                                {!! \App\Services\CommentMentions::highlight($comment->commentText(), $mentionUsers) !!}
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
        <div class="pt-4 border-t border-gray-200 dark:border-white/10" x-data="makeMentionBox()" @click.outside="open = false">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Novo comentário</label>
            <div style="position: relative;">
                <div
                    x-show="open"
                    x-cloak
                    class="rounded-lg border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900"
                    style="position: absolute; bottom: 100%; left: 0; right: 0; margin-bottom: 0.25rem; max-height: 200px; overflow-y: auto; z-index: 50;"
                >
                    <template x-for="(user, idx) in filtered" :key="user.id">
                        <button
                            type="button"
                            x-on:mousedown.prevent="select(user, $refs.input)"
                            x-on:mouseenter="activeIndex = idx"
                            class="flex w-full items-center justify-between px-3 py-2 text-left text-sm text-gray-900 dark:text-white"
                            x-bind:style="activeIndex === idx ? 'background-color: rgba(var(--primary-500), 0.14);' : ''"
                        >
                            <span class="font-medium" x-text="'@' + user.name"></span>
                            <span x-show="user.role" class="text-xs text-gray-500 dark:text-gray-400" x-text="user.role"></span>
                        </button>
                    </template>
                </div>

                <textarea
                    x-ref="input"
                    wire:model="new_treatment"
                    x-on:input="onInput($el)"
                    x-on:click="onInput($el)"
                    x-on:keydown="onKeydown($event, $el)"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500"
                    rows="3"
                    placeholder="Escreva aqui seu comentário... (use @ para marcar participantes)"
                ></textarea>
            </div>
            <div class="mt-2 flex justify-end">
                <x-filament::button wire:click="addTreatment" x-on:click="open = false" type="button" color="primary" icon="heroicon-m-paper-airplane">
                    Registrar comentário
                </x-filament::button>
            </div>
        </div>
    @endif
</div>
