<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(
        private Subscription $subscription,
        private int $daysLeft
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->daysLeft === 1
            ? 'Votre abonnement expire demain !'
            : "Votre abonnement expire dans {$this->daysLeft} jours";

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Bonjour {$notifiable->name},")
            ->line($subject)
            ->line("Plan : {$this->subscription->plan}")
            ->line("Date d'expiration : {$this->subscription->date_fin->format('d/m/Y')}")
            ->line('Veuillez renouveler votre abonnement pour continuer à utiliser l\'application.')
            ->action('Renouveler maintenant', env('FRONTEND_URL', 'http://localhost:5173') . '/subscriptions')
            ->salutation('L\'équipe POS SaaS');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription_expiring',
            'days_left' => $this->daysLeft,
            'subscription_id' => $this->subscription->id,
            'plan' => $this->subscription->plan,
            'date_fin' => $this->subscription->date_fin->toDateString(),
            'message' => $this->daysLeft === 1
                ? 'Votre abonnement expire demain !'
                : "Votre abonnement expire dans {$this->daysLeft} jours.",
        ];
    }
}
