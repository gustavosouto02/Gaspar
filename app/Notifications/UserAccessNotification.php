<?php

namespace App\Notifications;

use App\Support\InitialAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserAccessNotification extends Notification
{
    use Queueable;

    public function __construct(public string $password) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Seu acesso ao '.config('app.name'))
            ->greeting('Olá, '.explode(' ', trim($notifiable->name))[0].'!')
            ->line('Seu acesso ao sistema foi criado.')
            ->line('**E-mail:** '.$notifiable->email)
            ->line('**Senha provisória:** '.$this->password)
            ->action('Acessar o sistema', InitialAccess::loginUrl())
            ->line('No primeiro acesso você precisará definir a sua própria senha.');
    }
}
