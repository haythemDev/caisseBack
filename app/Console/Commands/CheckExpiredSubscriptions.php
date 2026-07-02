<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Command;

class CheckExpiredSubscriptions extends Command
{
    protected $signature = 'subscriptions:check-expired';
    protected $description = 'Vérifie et suspend les abonnements expirés';

    public function handle(): int
    {
        $expired = Subscription::withoutGlobalScopes()
            ->where('status', 'actif')
            ->whereNotNull('date_fin')
            ->where('date_fin', '<', now())
            ->get();

        $count = 0;
        foreach ($expired as $subscription) {
            $subscription->update(['status' => 'expire']);

            activity('subscriptions')
                ->performedOn($subscription)
                ->log('Abonnement expiré automatiquement');

            $count++;
        }

        $this->info("{$count} abonnement(s) expiré(s) et suspendu(s).");

        return Command::SUCCESS;
    }
}
