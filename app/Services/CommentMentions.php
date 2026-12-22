<?php

namespace App\Services;

use App\Models\Demand;
use App\Models\ProcessMember;
use App\Models\Project;
use App\Models\User;
use App\Notifications\CommentMentionNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CommentMentions
{
    /**
     * Usuários ativos participantes do processo (para Demanda) ou do projeto (para Projeto).
     *
     * @return Collection<int, User>
     */
    public static function participants(Model $owner): Collection
    {
        $ids = [];
        $names = [];

        if ($owner instanceof Demand) {
            if ($owner->entity_id) {
                $ids = ProcessMember::where('entity_id', $owner->entity_id)
                    ->pluck('user_id')
                    ->all();

                $entity = $owner->entity()->with('macroprocess')->first();
                if ($entity?->manager_id) {
                    $ids[] = $entity->manager_id;
                }
                if ($entity?->macroprocess?->manager_id) {
                    $ids[] = $entity->macroprocess->manager_id;
                }
            }

            array_push($ids, $owner->requested_by, $owner->assigned_to, $owner->created_by);
        } elseif ($owner instanceof Project) {
            $ids = array_merge(
                $owner->managers()->pluck('users.id')->all(),
                $owner->members()->pluck('users.id')->all(),
            );

            if ($owner->entity_id) {
                $ids = array_merge(
                    $ids,
                    ProcessMember::where('entity_id', $owner->entity_id)->pluck('user_id')->all(),
                );

                $entityManagerId = $owner->entity?->manager_id;
                if ($entityManagerId) {
                    $ids[] = $entityManagerId;
                }
            }

            $names = array_values(array_filter([
                $owner->contact_name,
                $owner->sponsor_name,
                $owner->scrum_master_name,
                $owner->product_owner_name,
            ], fn ($name) => is_string($name) && trim($name) !== ''));
        }

        $ids = array_values(array_unique(array_filter($ids)));

        if (empty($ids) && empty($names)) {
            return collect();
        }

        return User::with('processRole')
            ->where('is_active', true)
            ->where(function ($query) use ($ids, $names) {
                if (! empty($ids)) {
                    $query->whereIn('id', $ids);
                }
                if (! empty($names)) {
                    $method = empty($ids) ? 'whereIn' : 'orWhereIn';
                    $query->{$method}('name', $names);
                }
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Extrai os usuários participantes efetivamente mencionados no texto via "@Nome".
     *
     * @param  Collection<int, User>|null  $participants
     * @return Collection<int, User>
     */
    public static function extract(string $text, Model $owner, ?Collection $participants = null): Collection
    {
        if (! str_contains($text, '@')) {
            return collect();
        }

        $participants ??= self::participants($owner);
        $pattern = self::buildPattern($participants);

        if (! $pattern || ! preg_match_all($pattern, $text, $matches)) {
            return collect();
        }

        $byLowerName = $participants->groupBy(fn (User $u) => mb_strtolower($u->name));
        $matched = collect();

        foreach ($matches[1] as $rawName) {
            foreach ($byLowerName->get(mb_strtolower($rawName), collect()) as $user) {
                $matched->put($user->id, $user);
            }
        }

        return $matched->values();
    }

    /**
     * Escapa o texto do comentário e destaca visualmente as menções válidas.
     *
     * @param  Collection<int, User>  $participants
     */
    public static function highlight(string $text, Collection $participants): string
    {
        $escaped = e($text);

        if (str_contains($escaped, '@') && $participants->isNotEmpty()) {
            $pattern = self::buildPattern($participants, escaped: true);

            if ($pattern) {
                $escaped = preg_replace(
                    $pattern,
                    '<span style="background-color: rgba(var(--primary-500), 0.16); color: rgb(var(--primary-500)); padding: 0.05rem 0.35rem; border-radius: 0.25rem; font-weight: 600;">$0</span>',
                    $escaped,
                ) ?? $escaped;
            }
        }

        return nl2br($escaped);
    }

    /**
     * Envia notificação por e-mail para participantes recém-mencionados no comentário.
     */
    public static function notify(Model $comment, Model $owner, ?string $previousText = null): void
    {
        $text = trim($comment->commentText());
        if ($text === '' || ! str_contains($text, '@')) {
            return;
        }

        $participants = self::participants($owner);
        $mentioned = self::extract($text, $owner, $participants);

        if ($previousText !== null && str_contains($previousText, '@')) {
            $alreadyIds = self::extract($previousText, $owner, $participants)->pluck('id')->all();
            $mentioned = $mentioned->reject(fn (User $u) => in_array($u->id, $alreadyIds, true));
        }

        $recipients = $mentioned->filter(
            fn (User $u) => (string) $u->id !== (string) $comment->user_id && filled($u->email)
        )->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $authorName = $comment->user?->name ?? 'Usuário';

        DB::afterCommit(function () use ($recipients, $owner, $authorName, $text) {
            foreach ($recipients as $recipient) {
                try {
                    $recipient->notify(new CommentMentionNotification($owner, $authorName, $text));
                } catch (\Throwable $e) {
                    Log::warning("Falha ao enviar notificação de menção em comentário: {$e->getMessage()}");
                }
            }
        });
    }

    /**
     * @param  Collection<int, User>  $participants
     */
    private static function buildPattern(Collection $participants, bool $escaped = false): ?string
    {
        $names = $participants
            ->pluck('name')
            ->filter(fn ($name) => is_string($name) && trim($name) !== '')
            ->unique()
            ->sortByDesc(fn (string $name) => mb_strlen($name))
            ->map(fn (string $name) => preg_quote($escaped ? e($name) : $name, '/'))
            ->values()
            ->all();

        if (empty($names)) {
            return null;
        }

        return '/(?<![\p{L}\p{N}_])@('.implode('|', $names).')(?![\p{L}\p{N}_])/iu';
    }
}
