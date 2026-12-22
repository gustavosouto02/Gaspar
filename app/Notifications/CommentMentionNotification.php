<?php

namespace App\Notifications;

use App\Filament\Resources\DemandResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Demand;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Gate;

class CommentMentionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Model $owner,
        public string $authorName,
        public string $commentText,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$url, $contextLabel, $actionLabel] = $this->ownerContext($notifiable);

        return (new MailMessage)
            ->subject("@{$this->authorName} te marcou em um comentário - {$contextLabel}")
            ->greeting('Olá, '.explode(' ', $notifiable->name)[0].'!')
            ->line("@{$this->authorName} te marcou em um comentário {$this->commentText}")
            ->line("Registro: **{$contextLabel}**")
            ->action($actionLabel, $url)
            ->line('Obrigado por usar o sistema Gaspar!');
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function ownerContext(object $notifiable): array
    {
        $canEdit = Gate::forUser($notifiable)->allows('update', $this->owner);

        if ($this->owner instanceof Demand) {
            $code = $this->owner->code ?: '#'.strtoupper(substr($this->owner->id, 0, 8));
            $url = DemandResource::getUrl($canEdit ? 'edit' : 'view', ['record' => $this->owner]);

            return [$url, "Demanda {$code} - {$this->owner->title}", 'Acessar demanda'];
        }

        if ($this->owner instanceof Project) {
            $url = ProjectResource::getUrl($canEdit ? 'edit' : 'view', ['record' => $this->owner]);

            return [$url, "Projeto {$this->owner->display_name}", 'Acessar projeto'];
        }

        return [url('/admin'), 'Registro', 'Acessar sistema'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
