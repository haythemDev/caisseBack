<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionExpiringNotification;
use Illuminate\Console\Command;

class NotifyExpiringSubscriptions extends Command
{
    protected $signature = 'subscriptions:notify-expiring';
    protected $description = 'Envoie des notifications pour les abonnements expirant bientôt (J-7 et J-1)';

    public function handle(): int
    {
        $this->notifyAtDays(7);
        $this->notifyAtDays(1);

        return Command::SUCCESS;
    }

    private function notifyAtDays(int $days): void
    {
        $targetDate = now()->addDays($days)->toDateString();

        $subscriptions = Subscription::withoutGlobalScopes()
            ->where('status', 'actif')
            ->whereDate('date_fin', $targetDate)
            ->with('company.users')
            ->get();

        $count = 0;
        foreach ($subscriptions as $subscription) {
            $admins = $subscription->company->users()
                ->where('is_active', true)
                ->role(['admin'])
                ->get();

            foreach ($admins as $admin) {
                $admin->notify(new SubscriptionExpiringNotification($subscription, $days));
            }

            $count += $admins->count();
        }

        $this->info("J-{$days}: {$count} notification(s) envoyée(s).");
    }
}
