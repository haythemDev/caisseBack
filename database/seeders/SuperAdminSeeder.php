<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@pos-saas.com'],
            [
                'name' => 'Super Admin',
                'password' => 'password',
                'is_active' => true,
                'company_id' => null,
            ]
        );

        $admin->assignRole('super_admin');
    }
}
