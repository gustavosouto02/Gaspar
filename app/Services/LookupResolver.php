<?php

namespace App\Services;

use App\Enums\FieldTypeEnum;
use App\Models\Client;
use App\Models\CustomEntity;
use App\Models\CustomRecord;
use App\Models\CustomRecordType;
use App\Models\Macroprocess;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Origens possíveis do campo "Vínculo com cadastro" (FieldTypeEnum::COMBO).
 *
 * A configuração do campo fica em options_json:
 * { "source": "client|project|supplier|user|macroprocess|process|record_type",
 *   "record_type_id": "<uuid, só quando source = record_type>",
 *   "field": "native:<coluna>|custom:<chave do campo>" (opcional) }
 *
 * Com "field", o vínculo mostra só esse dado do registro (ex.: CPF) em vez do
 * nome; sem ele, o rótulo é o de sempre. O valor guardado continua sendo o UUID.
 *
 * O valor guardado é o UUID do registro. Registro apagado devolve null em
 * label(); quem exibe decide o texto (REMOVED).
 */
class LookupResolver
{
    public const REMOVED = '(removido)';

    public const RECORD_TYPE = 'record_type';

    private const LIMIT = 50;

    /** @var array<string, string|null> chave do campo-rótulo por cadastro */
    private array $labelKeys = [];

    /** @var array<string, string|null> rótulo já resolvido por origem + id (null = removido) */
    private array $labels = [];

    /**
     * @return array<string, string>
     */
    public static function sourceOptions(): array
    {
        return [
            'client' => 'Clientes',
            'project' => 'Projetos',
            'supplier' => 'Fornecedores',
            'user' => 'Usuários',
            'macroprocess' => 'Macroprocessos',
            'process' => 'Processos',
            self::RECORD_TYPE => 'Outros Cadastros',
        ];
    }

    /**
     * Colunas nativas preenchíveis que podem ser escolhidas como dado do vínculo,
     * por cadastro. Ficam de fora senha, chaves internas, anexos e o que o sistema gera
     * (código, número, sigla).
     */
    private const NATIVE_FIELDS = [
        'client' => [
            'name' => 'Nome', 'email' => 'E-mail', 'phone' => 'Telefone', 'is_active' => 'Ativo',
        ],
        'user' => [
            'name' => 'Nome', 'email' => 'E-mail', 'phone' => 'Telefone',
            'user_role' => 'Perfil', 'process_role_id' => 'Perfil de processo', 'is_active' => 'Ativo',
        ],
        'supplier' => [
            'name' => 'Nome', 'email' => 'E-mail', 'phone' => 'Telefone',
            'business' => 'Ramo de atuação', 'description' => 'Descrição',
        ],
        'project' => [
            'client_id' => 'Cliente', 'name' => 'Nome',
            'description' => 'Descrição', 'status' => 'Status', 'is_active' => 'Ativo',
            'start_date_forecast' => 'Início previsto', 'end_date_forecast' => 'Término previsto', 'end_date' => 'Término',
            'contact_name' => 'Contato', 'sponsor_name' => 'Sponsor', 'scrum_master_name' => 'Scrum Master',
            'product_owner_name' => 'Product Owner', 'budget' => 'Orçamento', 'spent' => 'Gasto',
            'sponsor_rating' => 'Avaliação do sponsor', 'sponsor_comment' => 'Comentário do sponsor',
        ],
        'macroprocess' => [
            'name' => 'Nome', 'description' => 'Descrição',
            'value_chain_function' => 'Função na cadeia de valor', 'manager_id' => 'Gestor', 'is_active' => 'Ativo',
        ],
        'process' => [
            'name' => 'Nome', 'macroprocess_id' => 'Macroprocesso', 'description' => 'Descrição',
            'purpose' => 'Propósito', 'sla_hours' => 'SLA (horas)', 'manager_id' => 'Gestor', 'is_active' => 'Ativo',
        ],
    ];

    /** Colunas que guardam o id de outro cadastro: mostram o nome dele. */
    private const RELATED_COLUMNS = [
        'client_id' => 'client',
        'process_role_id' => 'processRole',
        'manager_id' => 'manager',
        'macroprocess_id' => 'macroprocess',
    ];

    private const SYSTEM_MODELS = [
        'client' => Client::class,
        'user' => User::class,
        'supplier' => Supplier::class,
        'project' => Project::class,
        'macroprocess' => Macroprocess::class,
        'process' => CustomEntity::class,
    ];

    /**
     * Dados que o admin pode escolher para exibir no vínculo: colunas nativas
     * e campos customizados do cadastro. Moeda e vínculo ficam de fora
     * (visibilidade própria / vínculo dentro de vínculo).
     *
     * @return array<string, string> [referência => rótulo]
     */
    public static function fieldOptions(?string $source, ?string $recordTypeId = null): array
    {
        $options = [];
        foreach (self::NATIVE_FIELDS[$source] ?? [] as $column => $label) {
            $options["native:{$column}"] = $label;
        }

        $type = match (true) {
            $source === self::RECORD_TYPE && filled($recordTypeId) => CustomRecordType::find($recordTypeId),
            isset(self::SYSTEM_MODELS[$source]) => CustomRecordType::where('is_system', true)
                ->where('model_class', self::SYSTEM_MODELS[$source])->first(),
            default => null,
        };

        foreach ($type?->fields ?? [] as $field) {
            if (! in_array($field->field_type, [FieldTypeEnum::CURRENCY, FieldTypeEnum::COMBO], true)) {
                $options["custom:{$field->key}"] = $field->name;
            }
        }

        return $options;
    }

    /**
     * Valor do dado escolhido no registro (null quando vazio ou sem escolha).
     */
    private function fieldValue(Model $model, ?string $ref): ?string
    {
        if (blank($ref) || ! str_contains($ref, ':')) {
            return null;
        }

        [$kind, $name] = explode(':', $ref, 2);
        $value = match ($kind) {
            'native' => isset(self::NATIVE_FIELDS[$this->sourceOf($model)][$name]) ? $this->nativeValue($model, $name) : null,
            'custom' => ($model instanceof CustomRecord ? $model->data_json : $model->custom_data)[$name] ?? null,
            default => null,
        };

        return is_scalar($value) && filled($value) ? (string) $value : null;
    }

    /**
     * Valor de uma coluna nativa já legível: nome do registro relacionado,
     * rótulo do enum, data em d/m/Y e Sim/Não.
     */
    private function nativeValue(Model $model, string $column): mixed
    {
        if (isset(self::RELATED_COLUMNS[$column])) {
            return $model->{self::RELATED_COLUMNS[$column]}?->name;
        }

        $value = $model->getAttribute($column);

        return match (true) {
            $value instanceof \BackedEnum => method_exists($value, 'label')
                ? $value->label()
                : (method_exists($value, 'options') ? ($value::options()[$value->value] ?? $value->value) : $value->value),
            $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
            is_bool($value) => $value ? 'Sim' : 'Não',
            default => $value,
        };
    }

    private function sourceOf(Model $model): ?string
    {
        return array_search($model::class, self::SYSTEM_MODELS, true) ?: null;
    }

    /**
     * Coluna (já escapada) do dado escolhido, para filtrar no banco.
     */
    private function fieldColumn(Builder $query, string $source, ?string $ref): ?string
    {
        if (blank($ref) || ! str_contains($ref, ':')) {
            return null;
        }

        [$kind, $name] = explode(':', $ref, 2);
        $grammar = $query->getQuery()->getGrammar();

        return match (true) {
            $kind === 'native' && isset(self::NATIVE_FIELDS[$source][$name]) && ! isset(self::RELATED_COLUMNS[$name]) => $grammar->wrap($name),
            $kind === 'custom' => $grammar->wrap(($source === self::RECORD_TYPE ? 'data_json' : 'custom_data')."->{$name}"),
            default => null,
        };
    }

    /**
     * Resultados da busca paginada: [uuid => rótulo].
     *
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public function search(array $config, string $term): array
    {
        $query = $this->query($config);
        if (! $query) {
            return [];
        }

        $term = trim($term);
        $source = $config['source'] ?? null;

        if ($source === self::RECORD_TYPE) {
            return $this->searchRecords($query, $term, (string) $config['record_type_id'], $config['field'] ?? null);
        }

        if ($term !== '') {
            $column = $this->fieldColumn($query, $source, $config['field'] ?? null);
            $query->where(function (Builder $q) use ($source, $term, $column) {
                $q->where('name', 'like', "%{$term}%");
                if (in_array($source, ['project', 'macroprocess'], true)) {
                    $q->orWhere('acronym', 'like', "%{$term}%");
                }
                if ($column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE ?", ['%'.mb_strtolower($term).'%']);
                }
            });
        }

        $with = $source === 'process' ? ['macroprocess'] : [];

        if ($source === 'process') {
            // Só processos ativos, como no formulário da demanda
            $query->where('is_active', true);
        }

        return $query->with($with)->orderBy('name')->limit(self::LIMIT)->get()
            ->mapWithKeys(fn ($model) => [$model->getKey() => $this->modelLabel($source, $model, $config['field'] ?? null, forSearch: true)])
            ->all();
    }

    /**
     * Rótulo do registro ou null quando ele não existe mais.
     *
     * @param  array<string, mixed>  $config
     */
    public function label(array $config, mixed $id): ?string
    {
        if (blank($id) || ! is_string($id)) {
            return null;
        }

        // Uma célula por registro repete o mesmo vínculo: guarda o rótulo (inclusive "removido")
        $cacheKey = ($config['source'] ?? '').'|'.($config['record_type_id'] ?? '').'|'.($config['field'] ?? '').'|'.$id;
        if (array_key_exists($cacheKey, $this->labels)) {
            return $this->labels[$cacheKey];
        }

        $query = $this->query($config, forLabel: true);
        if (! $query) {
            return null;
        }

        $model = $query->whereKey($id)->first();

        return $this->labels[$cacheKey] = $model ? $this->modelLabel($config['source'], $model, $config['field'] ?? null) : null;
    }

    private function query(array $config, bool $forLabel = false): ?Builder
    {
        $query = match ($config['source'] ?? null) {
            'client' => Client::query(),
            'project' => Project::query(),
            'supplier' => Supplier::query(),
            // Na busca só entram usuários ativos; o rótulo de quem já estava
            // vinculado continua aparecendo se o usuário for desativado.
            'user' => $forLabel ? User::query() : User::query()->where('is_active', true),
            'macroprocess' => Macroprocess::query(),
            'process' => CustomEntity::query(),
            self::RECORD_TYPE => filled($config['record_type_id'] ?? null)
                ? CustomRecord::query()->where('custom_record_type_id', $config['record_type_id'])
                : null,
            default => null,
        };

        return $query;
    }

    /**
     * Com dado escolhido: só ele quando selecionado; "dado — rótulo" na busca,
     * para distinguir registros com o mesmo valor. Sem dado no registro, cai
     * no código dele.
     */
    private function modelLabel(string $source, mixed $model, ?string $field = null, bool $forSearch = false): string
    {
        $default = $this->defaultLabel($source, $model);

        if (blank($field)) {
            return $default;
        }

        $value = $this->fieldValue($model, $field);
        if ($value === null) {
            return filled($model->code ?? null) ? (string) $model->code : $default;
        }

        return $forSearch ? "{$value} — {$default}" : $value;
    }

    private function defaultLabel(string $source, mixed $model): string
    {
        return match ($source) {
            'project' => $model->display_name,
            'macroprocess', 'process' => $model->full_display_name,
            self::RECORD_TYPE => $this->recordLabel($model),
            default => (string) $model->name,
        };
    }

    /**
     * Código + valor do primeiro campo (que não seja de valor) do cadastro.
     */
    private function recordLabel(CustomRecord $record): string
    {
        $key = $this->labelKey($record->custom_record_type_id);
        $value = $key ? ($record->data_json[$key] ?? null) : null;

        return is_scalar($value) && filled($value)
            ? "{$record->code} - {$value}"
            : (string) $record->code;
    }

    /**
     * Chave do campo usado no rótulo, descoberta uma vez por cadastro.
     */
    private function labelKey(string $recordTypeId): ?string
    {
        if (! array_key_exists($recordTypeId, $this->labelKeys)) {
            $type = CustomRecordType::with('fields')->find($recordTypeId);
            $this->labelKeys[$recordTypeId] = $type?->fields->first(
                fn ($f) => $f->field_type !== FieldTypeEnum::CURRENCY
                    && $f->field_type !== FieldTypeEnum::COMBO
            )?->key;
        }

        return $this->labelKeys[$recordTypeId];
    }

    /**
     * A busca é feita no banco (código e campo-rótulo), então não depende
     * do total de registros do cadastro.
     */
    private function searchRecords(Builder $query, string $term, string $recordTypeId, ?string $field = null): array
    {
        if ($term !== '') {
            $key = $this->labelKey($recordTypeId);

            $fieldColumn = $this->fieldColumn($query, self::RECORD_TYPE, $field);

            $query->where(function (Builder $q) use ($term, $key, $fieldColumn) {
                $q->where('code', 'like', "%{$term}%");
                if ($key) {
                    // Case-insensitive: no MySQL o JSON é comparado em utf8mb4_bin.
                    $column = $q->getQuery()->getGrammar()->wrap("data_json->{$key}");
                    $q->orWhereRaw("LOWER({$column}) LIKE ?", ['%'.mb_strtolower($term).'%']);
                }
                if ($fieldColumn) {
                    $q->orWhereRaw("LOWER({$fieldColumn}) LIKE ?", ['%'.mb_strtolower($term).'%']);
                }
            });
        }

        return $query->orderBy('code')->limit(self::LIMIT)->get()
            ->mapWithKeys(fn (CustomRecord $r) => [$r->getKey() => $this->modelLabel(self::RECORD_TYPE, $r, $field, forSearch: true)])
            ->all();
    }
}
