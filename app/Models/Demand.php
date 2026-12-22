<?php

namespace App\Models;

use App\Concerns\HasSequentialCode;
use App\Concerns\LogsActivity;
use App\Enums\DemandPriorityEnum;
use App\Enums\DemandStatusEnum;
use App\Enums\FieldTypeEnum;
use App\Enums\SatisfactionRatingEnum;
use App\Services\MoneyFieldVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property Carbon|null $last_deadline_alert_date
 * @property Carbon|null $sla_due_at
 * @property Carbon|null $completed_at
 * @property-read Carbon|null $deadline
 */
class Demand extends Model
{
    use HasFactory, HasSequentialCode, HasUuids, LogsActivity;

    protected string $sequentialCodePrefix = 'DEM';

    protected string $sequentialCodeColumn = 'code';

    protected $fillable = [
        'code',
        'entity_id',
        'process_status_id',
        'client_id',
        'project_id',
        'supplier_id',
        'requested_by',
        'assigned_to',
        'created_by',
        'parent_demand_id',
        'title',
        'description',
        'status',
        'priority',
        'sla_due_at',
        'last_deadline_alert_date',
        'started_at',
        'completed_at',
        'satisfaction_rating',
        'satisfaction_comment',
        'satisfaction_evaluated_at',
        'attachments',
    ];

    protected $casts = [
        'status' => DemandStatusEnum::class,
        'priority' => DemandPriorityEnum::class,
        'satisfaction_rating' => SatisfactionRatingEnum::class,
        'satisfaction_evaluated_at' => 'datetime',
        'sla_due_at' => 'datetime',
        'last_deadline_alert_date' => 'date',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'attachments' => 'array',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    protected static function booted(): void
    {
        static::creating(function (Demand $demand) {
            // Se o processo possuir sla_hours configurado e o prazo não foi definido manualmente, calcula automaticamente.
            // O SLA corre a partir do envio: rascunho nasce sem prazo
            if ($demand->status !== DemandStatusEnum::DRAFT && empty($demand->sla_due_at)) {
                $demand->sla_due_at = static::slaDeadlineFor($demand->entity_id);
            }
        });

        static::updating(function (Demand $demand) {
            // Transição automática para Avaliada quando a nota de avaliação é informada e a demanda está encerrada
            if ($demand->isDirty('satisfaction_rating') && ! empty($demand->satisfaction_rating)) {
                $isClosed = $demand->status === DemandStatusEnum::CLOSED
                    || $demand->processStatus?->isClosed();

                if ($isClosed) {
                    $evaluatedStatus = ProcessStatus::findBySystemKey('evaluated');
                    if ($evaluatedStatus) {
                        $demand->process_status_id = $evaluatedStatus->id;
                        $demand->status = DemandStatusEnum::EVALUATED;
                    }
                    if (empty($demand->satisfaction_evaluated_at)) {
                        $demand->satisfaction_evaluated_at = now();
                    }
                }
            }
        });
    }

    /** Prazo SLA contado a partir de $from (padrão: agora); null quando o processo não tem sla_hours */
    public static function slaDeadlineFor(?string $entityId, ?Carbon $from = null): ?Carbon
    {
        $hours = $entityId ? CustomEntity::find($entityId)?->sla_hours : null;

        return $hours ? ($from ?? now())->copy()->addHours($hours) : null;
    }

    /**
     * Prazo a exibir: rascunho não tem prazo, mesmo que tenha um `sla_due_at` antigo gravado.
     */
    public function getDeadlineAttribute(): ?Carbon
    {
        return $this->status === DemandStatusEnum::DRAFT ? null : $this->sla_due_at;
    }

    /** Indica se a demanda ainda está aberta (não encerrada, cancelada, avaliada nem concluída) */
    public function isOpen(): bool
    {
        $finished = [
            DemandStatusEnum::CLOSED,
            DemandStatusEnum::CANCELED,
            DemandStatusEnum::EVALUATED,
            DemandStatusEnum::COMPLETED,
        ];

        return ! in_array($this->status, $finished, true)
            && ! $this->processStatus?->isClosed()
            && ! $this->processStatus?->isCanceled()
            && ! $this->processStatus?->isEvaluated();
    }

    /** Subdemanda só sob demanda principal (um único nível) e ainda não finalizada */
    public function acceptsSubdemands(): bool
    {
        return $this->parent_demand_id === null && $this->isOpen();
    }

    /** Só quem salvou o rascunho pode enviá-lo (vale inclusive para ADMIN) */
    public function canBeSubmittedBy(User $user): bool
    {
        return (string) ($this->created_by ?? $this->requested_by) === (string) $user->id;
    }

    /** Processo (CustomEntity) */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(CustomEntity::class, 'entity_id');
    }

    /** Situação atual */
    public function processStatus(): BelongsTo
    {
        return $this->belongsTo(ProcessStatus::class, 'process_status_id');
    }

    /** Cliente */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /** Fornecedor (nulo = "Não atua") */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    /** Projeto */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /** Demandante */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Responsável */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Criador */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Demanda mãe (para subdemandas) */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Demand::class, 'parent_demand_id');
    }

    /** Subdemandas */
    public function children(): HasMany
    {
        return $this->hasMany(Demand::class, 'parent_demand_id');
    }

    /** Relatos de tratamento */
    public function comments(): HasMany
    {
        return $this->hasMany(DemandComment::class)->latest();
    }

    /** Valores dos campos customizados do processo */
    public function fieldValues(): HasMany
    {
        return $this->hasMany(DemandFieldValue::class);
    }

    /** Verifica se a demanda pode ser concluída (sem subdemandas pendentes) */
    public function canBeCompleted(): bool
    {
        return ! $this->hasPendingChildren();
    }

    /**
     * Todos os usuários envolvidos no processo da demanda: demandante,
     * responsável atual e membros do processo (entidade), sem duplicatas.
     *
     * @return Collection<int, User>
     */
    public function processParticipants(): Collection
    {
        $memberUsers = ProcessMember::where('entity_id', $this->entity_id)
            ->with('user')
            ->get()
            ->pluck('user');

        return collect([$this->requester, $this->assignee])
            ->merge($memberUsers)
            ->filter()
            ->unique('id')
            ->values();
    }

    /** Verifica se há subdemandas pendentes (ativas ou em rascunho) */
    public function hasPendingChildren(): bool
    {
        return $this->children()
            ->whereIn('status', [DemandStatusEnum::ACTIVE->value, DemandStatusEnum::DRAFT->value])
            ->exists();
    }

    /**
     * Auto-atribui o responsável (assigned_to) com base na situação atual
     * e nos papéis permitidos para as próximas transições.
     */
    public function autoAssign(): void
    {
        if (! $this->process_status_id) {
            $this->updateQuietly(['assigned_to' => null]);

            return;
        }

        $transitions = StatusTransition::where('entity_id', $this->entity_id)
            ->where(function ($q) {
                $q->whereNull('from_status_id')
                    ->orWhere('from_status_id', $this->process_status_id);
            })
            ->where('to_status_id', '!=', $this->process_status_id)
            ->get();

        $updates = [];

        // Se não houver próximas transições, a demanda chegou ao fim do fluxo
        if ($transitions->isEmpty()) {
            $updates['assigned_to'] = null;
            // Demanda já encerrada/cancelada/avaliada mantém o status: "Concluída"
            // só vale para fim de fluxo numa situação que não encerra a demanda
            $alreadyFinished = in_array($this->status, [
                DemandStatusEnum::CLOSED,
                DemandStatusEnum::CANCELED,
                DemandStatusEnum::EVALUATED,
            ], true);
            if (! $alreadyFinished && $this->status !== DemandStatusEnum::COMPLETED) {
                $updates['status'] = DemandStatusEnum::COMPLETED;
                $updates['completed_at'] = now();
            }
            $this->updateQuietly($updates);

            return;
        } else {
            // Se houver transições e estava concluída, reabre
            if ($this->status === DemandStatusEnum::COMPLETED) {
                $updates['status'] = DemandStatusEnum::ACTIVE;
                $updates['completed_at'] = null;
            }
        }

        $roleIds = [];
        $allowRequester = false;

        foreach ($transitions as $transition) {
            $roles = $transition->allowed_role_ids ?? [];
            if (empty($roles)) {
                continue;
            }
            if (in_array('__requester__', $roles)) {
                $allowRequester = true;
            }
            $roleIds = array_merge($roleIds, array_diff($roles, ['__requester__', '__assignee__']));
        }

        $roleIds = array_unique($roleIds);

        // Se só o demandante pode atuar, volta para ele
        if ($allowRequester && empty($roleIds)) {
            if ($this->requested_by !== $this->assigned_to) {
                $updates['assigned_to'] = $this->requested_by;
            }
            if (! empty($updates)) {
                $this->updateQuietly($updates);
            }

            return;
        }

        // Busca membros do processo que tenham um dos papéis estáticos exigidos
        if (! empty($roleIds)) {
            $member = ProcessMember::where('entity_id', $this->entity_id)
                ->whereIn('process_role_id', $roleIds)
                ->first();

            if ($member && $member->user_id !== $this->assigned_to) {
                $updates['assigned_to'] = $member->user_id;
            } elseif (! $member && $this->assigned_to) {
                $updates['assigned_to'] = null;
            }
        }

        if (! empty($updates)) {
            $this->updateQuietly($updates);
        }
    }

    /**
     * Verifica se o usuário logado tem permissão para disparar alguma
     * transição a partir da situação atual da demanda.
     */
    public function canBeTransitionedBy(User $user): bool
    {
        if ($user->user_role?->value === 'ADMIN') {
            return true;
        }

        $transitions = StatusTransition::where('entity_id', $this->entity_id)
            ->where(function ($q) {
                $q->whereNull('from_status_id')
                    ->orWhere('from_status_id', $this->process_status_id);
            })
            ->get();

        foreach ($transitions as $transition) {
            if ($transition->canBeTriggeredBy($user, $this)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retorna uma string descrevendo quem são os responsáveis atuais
     * com base nas transições de status da etapa atual.
     */
    public function getCurrentResponsiblesAttribute(): string
    {
        if (! $this->process_status_id) {
            return '—';
        }

        $transitions = StatusTransition::where('entity_id', $this->entity_id)
            ->where(function ($q) {
                $q->whereNull('from_status_id')
                    ->orWhere('from_status_id', $this->process_status_id);
            })
            ->get();

        if ($transitions->isEmpty()) {
            return 'Sem próximas ações configuradas';
        }

        $labels = collect();
        $staticRoleIds = [];

        foreach ($transitions as $transition) {
            $roles = $transition->allowed_role_ids ?? [];
            if (empty($roles)) {
                return 'Qualquer membro do processo';
            }
            if (in_array('__requester__', $roles)) {
                $labels->push('Demandante ('.($this->requester?->name ?? '?').')');
            }
            if (in_array('__assignee__', $roles)) {
                $labels->push('Responsável atual ('.($this->assignee?->name ?? '?').')');
            }
            $staticRoleIds = array_merge($staticRoleIds, array_diff($roles, ['__requester__', '__assignee__']));
        }

        $staticRoleIds = array_unique($staticRoleIds);

        if (! empty($staticRoleIds)) {
            // Busca os papéis exigidos
            $roles = ProcessRole::whereIn('id', $staticRoleIds)->get();
            foreach ($roles as $role) {
                // Tenta achar quem são as pessoas com esse papel no processo
                $members = ProcessMember::with('user')
                    ->where('entity_id', $this->entity_id)
                    ->where('process_role_id', $role->id)
                    ->get();

                if ($members->isEmpty()) {
                    $labels->push("{$role->name} (Sem membros atribuídos)");
                } else {
                    $names = $members->map(fn ($m) => $m->user?->name)->filter()->implode(', ');
                    $labels->push("{$role->name} ({$names})");
                }
            }
        }

        return $labels->unique()->implode(' / ');
    }

    /**
     * Escopo para filtrar demandas que estão pendentes para um usuário
     * (Demandante, Responsável atual, ou papéis dinâmicos nas transições de status).
     */
    public function scopePendingForUser($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $userId = $user->id;
            $q->where('requested_by', $userId)
                ->orWhere('assigned_to', $userId)
                ->orWhereExists(function ($query) use ($userId) {
                    $query->select(DB::raw(1))
                        ->from('status_transitions')
                        ->whereColumn('status_transitions.entity_id', 'demands.entity_id')
                        ->where(function ($q2) {
                            $q2->whereColumn('status_transitions.from_status_id', 'demands.process_status_id')
                                ->orWhereNull('status_transitions.from_status_id');
                        })
                        ->where(function ($q3) use ($userId) {
                            $isSqlite = DB::connection()->getDriverName() === 'sqlite';
                            if ($isSqlite) {
                                $q3->whereNull('status_transitions.allowed_role_ids')
                                    ->orWhere('status_transitions.allowed_role_ids', '[]')
                                    ->orWhere('status_transitions.allowed_role_ids', '')
                                    ->orWhereRaw("status_transitions.allowed_role_ids LIKE '%\"__requester__\"%' AND demands.requested_by = ?", [$userId])
                                    ->orWhereRaw("status_transitions.allowed_role_ids LIKE '%\"__assignee__\"%' AND demands.assigned_to = ?", [$userId])
                                    ->orWhereExists(function ($q4) use ($userId) {
                                        $q4->select(DB::raw(1))
                                            ->from('process_members')
                                            ->whereColumn('process_members.entity_id', 'status_transitions.entity_id')
                                            ->where('process_members.user_id', $userId)
                                            ->whereRaw("status_transitions.allowed_role_ids LIKE '%' || process_members.process_role_id || '%'");
                                    });
                            } else {
                                $q3->whereNull('status_transitions.allowed_role_ids')
                                    ->orWhereRaw('JSON_LENGTH(status_transitions.allowed_role_ids) = 0')
                                    ->orWhereRaw("JSON_CONTAINS(status_transitions.allowed_role_ids, '\"__requester__\"') AND demands.requested_by = ?", [$userId])
                                    ->orWhereRaw("JSON_CONTAINS(status_transitions.allowed_role_ids, '\"__assignee__\"') AND demands.assigned_to = ?", [$userId])
                                    ->orWhereExists(function ($q4) use ($userId) {
                                        $q4->select(DB::raw(1))
                                            ->from('process_members')
                                            ->whereColumn('process_members.entity_id', 'status_transitions.entity_id')
                                            ->where('process_members.user_id', $userId)
                                            ->whereRaw('JSON_CONTAINS(status_transitions.allowed_role_ids, JSON_QUOTE(process_members.process_role_id))');
                                    });
                            }
                        });
                });
        });
    }

    /**
     * Escopo para demandas que exigem ação do usuário:
     * - Demandas ativas que dependem do usuário (executor, solicitante ou transições liberadas)
     * - Demandas encerradas aguardando avaliação de atendimento pelo solicitante
     */
    public function scopePendingActionForUser($query, User $user)
    {
        return $query->where(function ($outer) use ($user) {
            $outer->where(function ($activeQ) use ($user) {
                $activeQ->where('status', DemandStatusEnum::ACTIVE->value)
                    ->pendingForUser($user);
            })->orWhere(function ($evalQ) use ($user) {
                $evalQ->where('requested_by', $user->id)
                    ->where(function ($sq) {
                        $sq->where('status', DemandStatusEnum::CLOSED->value)
                            ->orWhereHas('processStatus', fn ($ps) => $ps->where('system_key', 'closed'));
                    })
                    ->whereNull('satisfaction_rating');
            });
        });
    }

    /**
     * Busca nos campos adicionais (`custom_data`) de um cadastro base. Quando o
     * usuário não pode ver os valores de moeda do cadastro, a busca deixa de usar
     * o JSON inteiro e olha só as chaves visíveis (não-moeda), para não achar a
     * demanda por um valor que ele não enxerga.
     */
    protected static function searchCustomData($query, string $modelClass, string $search): void
    {
        $type = CustomRecordType::where('model_class', $modelClass)
            ->where('is_system', true)
            ->with('fields')
            ->first();

        $user = auth()->user();
        $moneyVisibility = app(MoneyFieldVisibility::class);

        $hasHiddenMoney = $type && $type->fields->contains(
            fn ($field) => $moneyVisibility->isHiddenFor($user, $field, $type)
        );

        if (! $hasHiddenMoney) {
            $query->orWhere('custom_data', 'like', "%{$search}%");

            return;
        }

        foreach ($type->fields as $field) {
            if ($field->field_type !== FieldTypeEnum::CURRENCY) {
                $query->orWhere("custom_data->{$field->key}", 'like', "%{$search}%");
            }
        }
    }

    /**
     * Escopo para pesquisa global em múltiplos parâmetros da demanda:
     * - Título e descrição
     * - Código ID (com ou sem hashtag)
     * - Nome do Processo ou Sigla do Macroprocesso
     * - Nome da Situação
     * - Nome do Cliente e campos customizados do Cliente
     * - Nome do Projeto e campos customizados do Projeto
     * - Nome e e-mail do Solicitante e do Responsável
     * - Valores dos Campos Customizados do Processo (ex: "São Paulo")
     * - Nomes e Chaves dos Campos Customizados (ex: "Destino")
     * - Comentários e relatos de tratamento
     */
    public function scopeGlobalSearch($query, string $search)
    {
        $search = trim($search);
        if ($search === '') {
            return $query;
        }

        $clean = ltrim($search, '#');

        return $query->where(function ($q) use ($search, $clean) {
            // 1. Título e Descrição
            $q->where('demands.title', 'like', "%{$search}%")
                ->orWhere('demands.description', 'like', "%{$search}%");

            // 2. Código e ID da Demanda
            if ($clean !== '') {
                $q->orWhere('demands.code', 'like', "%{$clean}%")
                    ->orWhere('demands.id', 'like', "%{$clean}%");
            }

            // 3. Processo e Macroprocesso (Nome e Sigla)
            $q->orWhereHas('entity', function ($eq) use ($search) {
                $eq->where('name', 'like', "%{$search}%")
                    ->orWhereHas('macroprocess', function ($mq) use ($search) {
                        $mq->where('acronym', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });

            // 4. Situação
            $q->orWhereHas('processStatus', function ($sq) use ($search) {
                $sq->where('name', 'like', "%{$search}%");
            });

            // 5. Cliente (Nome e campos adicionais custom_data)
            $q->orWhereHas('client', function ($cq) use ($search) {
                $cq->where('name', 'like', "%{$search}%");
                static::searchCustomData($cq, Client::class, $search);
            });

            // 6. Projeto (Nome, Número e campos adicionais custom_data)
            $q->orWhereHas('project', function ($pq) use ($search, $clean) {
                $pq->where('name', 'like', "%{$search}%");
                static::searchCustomData($pq, Project::class, $search);
                if ($clean !== '') {
                    $pq->orWhere('number', 'like', "%{$clean}%");
                }
            });

            // 7. Solicitante ou Responsável
            $q->orWhereHas('requester', function ($rq) use ($search) {
                $rq->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })->orWhereHas('assignee', function ($aq) use ($search) {
                $aq->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });

            // 8. Campos Customizados da Demanda (Valores e Nomes dos Campos)
            // Valores de campos de valor (moeda) só entram na busca quando o usuário
            // pode vê-los no processo da demanda; o nome do campo continua pesquisável.
            $viewableEntityIds = app(MoneyFieldVisibility::class)->viewableEntityIds(auth()->user());

            $q->orWhereHas('fieldValues', function ($fvq) use ($search, $viewableEntityIds) {
                $fvq->where(function ($w) use ($search, $viewableEntityIds) {
                    $w->where(function ($valueQuery) use ($search, $viewableEntityIds) {
                        $valueQuery->where('value', 'like', "%{$search}%");

                        if ($viewableEntityIds !== null) {
                            $valueQuery->where(function ($visible) use ($viewableEntityIds) {
                                $visible->whereDoesntHave('customField', fn ($cf) => $cf->where('field_type', FieldTypeEnum::CURRENCY->value))
                                    ->orWhereHas('demand', fn ($d) => $d->whereIn('entity_id', $viewableEntityIds));
                            });
                        }
                    })->orWhereHas('customField', function ($cfq) use ($search) {
                        $cfq->where('name', 'like', "%{$search}%")
                            ->orWhere('key', 'like', "%{$search}%");
                    });
                });
            });

            // 9. Relatos e comentários de tratamento
            $q->orWhereHas('comments', function ($cmq) use ($search) {
                $cmq->where('comment', 'like', "%{$search}%");
            });
        });
    }
}
