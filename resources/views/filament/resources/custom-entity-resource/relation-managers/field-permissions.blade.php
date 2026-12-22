<div>
    @php
        $cellStyles = [
            'REQUIRED' => 'background-color: rgba(239, 68, 68, 0.12); color: rgb(185, 28, 28); border-color: rgba(239, 68, 68, 0.4);',
            'OPTIONAL' => 'background-color: rgba(34, 197, 94, 0.12); color: rgb(21, 128, 61); border-color: rgba(34, 197, 94, 0.4);',
            'READONLY' => 'background-color: rgba(245, 158, 11, 0.12); color: rgb(180, 83, 9); border-color: rgba(245, 158, 11, 0.4);',
            'HIDDEN'   => 'background-color: rgba(107, 114, 128, 0.15); color: rgb(75, 85, 99); border-color: rgba(107, 114, 128, 0.4);',
        ];
    @endphp

    {{-- Card com título, como as tabelas das demais abas --}}
    <x-filament::section>
        <x-slot name="heading">
            Permissões de Campos
        </x-slot>

        <div class="space-y-6">
            <div class="rounded-lg border border-info-300 bg-info-50 px-4 py-3 text-sm text-info-800 dark:border-info-600 dark:bg-info-950 dark:text-info-200">
                As permissões não exigem nova versão: ao alterar, a mudança vale para todas as versões do processo e para as demandas em andamento.
            </div>

            @if ($this->fields->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Este processo não possui campos customizados configurados.
                </p>
            @else
                <div class="max-w-md">
                    <label for="scope-selector" class="fi-fo-field-wrp-label inline-flex items-center gap-x-3 text-sm font-medium">
                        Público
                    </label>
                    <select
                        id="scope-selector"
                        wire:model.live="scope"
                        class="fi-select-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:bg-gray-900 dark:border-gray-700 dark:text-white"
                    >
                        <option value="participants">Participantes do processo</option>
                        <option value="readers">Leitores</option>
                    </select>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        @if ($this->isReaderScope())
                            Aplica-se a usuários fora do processo (exceto administradores e gestores autorizados). Por padrão, os campos iniciam como "Somente leitura".
                        @else
                            Por padrão, os campos iniciam como "Somente leitura".
                        @endif
                    </p>
                </div>

                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th class="px-4 py-3 text-left font-medium text-gray-700 dark:text-gray-200">Campo</th>
                                @foreach ($this->statuses as $status)
                                    <th class="px-4 py-3 text-left font-medium text-gray-700 dark:text-gray-200">
                                        {{ $status->name }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($this->fields as $field)
                                <tr>
                                    <td class="px-4 py-2 font-medium text-gray-900 dark:text-white whitespace-nowrap">
                                        {{ $field->name }}
                                    </td>
                                    @foreach ($this->statuses as $status)
                                        @php
                                            $current = $matrix[$field->id][$status->id] ?? \App\Enums\FieldPermissionEnum::READONLY->value;
                                        @endphp
                                        <td class="px-2 py-2">
                                            <select
                                                wire:model.live="matrix.{{ $field->id }}.{{ $status->id }}"
                                                @disabled($this->isReadOnly())
                                                class="block w-full rounded-lg border text-sm border-gray-300 dark:bg-gray-900 dark:border-gray-700 dark:text-white"
                                                style="{{ $cellStyles[$current] ?? '' }}"
                                            >
                                                @foreach ($this->permissionOptions as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @unless ($this->isReadOnly())
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        As alterações são salvas automaticamente.
                    </p>
                @endunless
            @endif
        </div>
    </x-filament::section>
</div>
