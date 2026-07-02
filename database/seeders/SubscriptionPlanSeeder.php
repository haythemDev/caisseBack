<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        SubscriptionPlan::firstOrCreate(
            ['billing_cycle' => 'monthly'],
            [
                'name' => 'Mensuel',
                'price' => 49.00,
                'duration_days' => 30,
                'description' => 'Abonnement mensuel avec accès complet',
                'is_active' => true,
            ]
        );

        SubscriptionPlan::firstOrCreate(
            ['billing_cycle' => 'annual'],
            [
                'name' => 'Annuel',
                'price' => 490.00,
                'duration_days' => 365,
                'description' => 'Abonnement annuel — 2 mois offerts',
                'is_active' => true,
            ]
        );
    }
}
