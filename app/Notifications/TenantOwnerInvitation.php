<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Invites a company user (the owner at onboarding, or anyone the company adds
 * later) to set their access password.
 *
 * The e-mail carries a signed, temporary link pointing to the invitation
 * acceptance page.
 */
class TenantOwnerInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = max(1, (int) config('tenant.invitation.expires_days'));

        $url = URL::temporarySignedRoute(
            'tenant.invitation.accept',
            now()->addDays($days),
            ['user' => $notifiable->getKey(), 'token' => $this->token],
        );

        $tenantName = $notifiable->tenant?->name;

        return (new MailMessage)
            ->subject('Convite para acessar '.config('app.name'))
            ->greeting('Olá, '.$notifiable->name.'!')
            ->line($tenantName === null
                ? 'Você foi convidado para acessar uma empresa na plataforma.'
                : 'Você foi convidado para acessar a empresa '.$tenantName.'.')
            ->action('Definir minha senha', $url)
            ->line('Este convite expira em '.$days.' dia(s).')
            ->line('Se você não esperava este convite, nenhuma ação é necessária.');
    }
}
