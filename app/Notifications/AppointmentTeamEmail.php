<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentTeamEmail extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly string $time,
        private readonly string $calendarUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->line($this->title.'.')
            ->line('Horário do agendamento: '.$this->time.'.')
            ->action('Abrir agenda', $this->calendarUrl)
            ->line('Você pode desativar estes avisos em Avisos por e-mail na Agenda.');
    }
}
