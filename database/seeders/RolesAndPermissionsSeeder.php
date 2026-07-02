<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Users
            'users.view', 'users.create', 'users.update', 'users.delete',
            // Products
            'products.view', 'products.create', 'products.update', 'products.delete',
            // Stock
            'stock.view', 'stock.create', 'stock.adjust', 'stock.inventory',
            // Sales
            'sales.create', 'sales.view', 'sales.return', 'sales.discount',
            // Customers
            'customers.view', 'customers.create', 'customers.update', 'customers.delete', 'customers.credit',
            // Suppliers
            'suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.delete',
            // Expenses
            'expenses.view', 'expenses.create', 'expenses.update', 'expenses.delete',
            // Reports
            'reports.sales', 'reports.stock', 'reports.expenses', 'reports.profit',
            // Settings
            'settings.view', 'settings.update', 'settings.backup',
            // Subscriptions
            'subscriptions.view', 'subscriptions.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Super Admin — toutes permissions (géré via Gate::before dans AuthServiceProvider)
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        // Admin société — tout sauf subscriptions.manage
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions(array_filter($permissions, fn($p) => $p !== 'subscriptions.manage'));

        // Manager — rapports, stock, ventes, clients, fournisseurs
        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->syncPermissions([
            'products.view', 'stock.view', 'stock.create', 'stock.adjust', 'stock.inventory',
            'sales.create', 'sales.view', 'sales.return', 'sales.discount',
            'customers.view', 'customers.create', 'customers.update', 'customers.credit',
            'suppliers.view',
            'expenses.view', 'expenses.create',
            'reports.sales', 'reports.stock', 'reports.expenses', 'reports.profit',
        ]);

        // Caissier — vente rapide, tickets, clients basique
        $caissier = Role::firstOrCreate(['name' => 'caissier', 'guard_name' => 'web']);
        $caissier->syncPermissions([
            'sales.create', 'sales.view',
            'products.view',
            'customers.view', 'customers.create',
            'stock.view',
        ]);
    }
}
