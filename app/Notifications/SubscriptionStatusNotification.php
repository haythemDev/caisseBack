<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        private Subscription $subscription,
        private string $action,
        private ?string $reason = null
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->greeting("Bonjour {$notifiable->name},");

        if ($this->action === 'validated') {
            $mail->subject('Votre abonnement a été activé !')
                ->line('Votre demande d\'abonnement a été validée.')
                ->line("Plan : {$this->subscription->plan}")
                ->line("Période : du {$this->subscription->date_debut->format('d/m/Y')} au {$this->subscription->date_fin->format('d/m/Y')}")
                ->line('Vous pouvez maintenant accéder à toutes les fonctionnalités.');
        } else {
            $mail->subject('Votre demande d\'abonnement a été rejetée')
                ->line('Votre demande d\'abonnement a été rejetée.')
                ->line("Motif : {$this->reason}")
                ->line('Vous pouvez soumettre une nouvelle demande.');
        }

        return $mail
            ->action('Accéder à l\'application', env('FRONTEND_URL', 'http://localhost:5173'))
            ->salutation('L\'équipe POS SaaS');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription_' . $this->action,
            'subscription_id' => $this->subscription->id,
            'plan' => $this->subscription->plan,
            'message' => $this->action === 'validated'
                ? 'Votre abonnement a été activé !'
                : 'Votre demande d\'abonnement a été rejetée.',
            'reason' => $this->reason,
        ];
    }
}
