<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentReminder extends Notification
{
    public function __construct(
        private readonly string $company,
        private readonly string $time,
        private readonly ?string $branch,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Lembrete de agendamento em '.$this->company)
            ->line("Seu agendamento em {$this->company} está marcado para {$this->time}.")
            ->when($this->branch !== null, fn (MailMessage $message) => $message->line('Unidade: '.$this->branch))
            ->line('Se precisar alterar o horário ou deixar de receber lembretes, fale com a barbearia.');
    }
}
