<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\WarehouseController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SettingsController;
use Illuminate\Support\Facades\Route;

// Auth publiques
Route::prefix('v1/auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
});

// Plans d'abonnement (public pour affichage)
Route::prefix('v1')->group(function () {
    Route::get('subscription-plans', [SubscriptionController::class, 'plans']);
});

// Routes authentifiées (sans vérification abonnement)
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('me', [AuthController::class, 'me']);
    Route::put('auth/profile', [AuthController::class, 'updateProfile']);

    // Abonnements (accessibles même si abonnement expiré)
    Route::get('subscriptions', [SubscriptionController::class, 'index']);
    Route::get('subscriptions/current', [SubscriptionController::class, 'current']);
    Route::post('subscriptions', [SubscriptionController::class, 'store']);
});

// Routes protégées (auth + abonnement actif)
Route::prefix('v1')->middleware(['auth:sanctum', 'tenant.active'])->group(function () {
    // Users
    Route::apiResource('users', UserController::class);
    Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive']);

    // Catégories
    Route::apiResource('categories', CategoryController::class);

    // Marques
    Route::apiResource('brands', BrandController::class);

    // Produits
    Route::apiResource('products', ProductController::class);
    Route::patch('products/{product}/toggle-active', [ProductController::class, 'toggleActive']);
    Route::get('products-search', [ProductController::class, 'search']);
    Route::get('products/{product}/barcode', [ProductController::class, 'barcode']);

    // Variantes produits
    Route::post('products/{product}/variants', [ProductController::class, 'storeVariant']);
    Route::put('products/{product}/variants/{variant}', [ProductController::class, 'updateVariant']);
    Route::delete('products/{product}/variants/{variant}', [ProductController::class, 'destroyVariant']);

    // Stock
    Route::get('stock', [StockController::class, 'index']);
    Route::get('stock/alerts', [StockController::class, 'alerts']);
    Route::get('stock/{product}', [StockController::class, 'show']);
    Route::post('stock/entry', [StockController::class, 'entry']);
    Route::post('stock/exit', [StockController::class, 'exit']);
    Route::post('stock/adjust', [StockController::class, 'adjust']);

    // Entrepôts
    Route::apiResource('warehouses', WarehouseController::class);

    // Inventaires
    Route::apiResource('inventories', InventoryController::class)->except(['destroy']);
    Route::post('inventories/{inventory}/complete', [InventoryController::class, 'complete']);
    Route::post('inventories/{inventory}/cancel', [InventoryController::class, 'cancel']);

    // Ventes
    Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show']);
    Route::get('sales/{sale}/ticket', [SaleController::class, 'ticket']);
    Route::get('sales/{sale}/invoice', [SaleController::class, 'invoice']);
    Route::post('sales/{sale}/return', [SaleController::class, 'processReturn']);

    // Clients
    Route::apiResource('customers', CustomerController::class);
    Route::get('customers/{customer}/sales', [CustomerController::class, 'sales']);
    Route::post('customers/{customer}/loyalty-points', [CustomerController::class, 'addLoyaltyPoints']);

    // Fournisseurs
    Route::apiResource('suppliers', SupplierController::class);

    // Dépenses
    Route::apiResource('expenses', ExpenseController::class);
    Route::get('expense-categories', [ExpenseController::class, 'categories']);
    Route::post('expense-categories', [ExpenseController::class, 'storeCategory']);
    Route::put('expense-categories/{category}', [ExpenseController::class, 'updateCategory']);

    // Rapports
    Route::get('reports/sales', [ReportController::class, 'sales']);
    Route::get('reports/stock', [ReportController::class, 'stock']);
    Route::get('reports/expenses', [ReportController::class, 'expenses']);
    Route::get('reports/profit', [ReportController::class, 'profit']);
    Route::get('reports/sales/pdf', [ReportController::class, 'exportSalesPdf']);

    // Paramètres
    Route::get('settings', [SettingsController::class, 'getSettings']);
    Route::put('settings/company', [SettingsController::class, 'update']);
    Route::post('settings/logo', [SettingsController::class, 'updateLogo']);
    Route::put('settings/config', [SettingsController::class, 'updateSettings']);
});

// Routes Super Admin
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
    Route::apiResource('companies', CompanyController::class);
    Route::patch('companies/{company}/toggle-active', [CompanyController::class, 'toggleActive']);
    Route::get('companies/{company}/users', [CompanyController::class, 'users']);

    // Gestion abonnements (Super Admin)
    Route::get('subscriptions', [SubscriptionController::class, 'adminIndex']);
    Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'adminShow']);
    Route::post('subscriptions/{subscription}/validate', [SubscriptionController::class, 'validate']);

    // Gestion plans
    Route::post('subscription-plans', [SubscriptionController::class, 'storePlan']);
    Route::put('subscription-plans/{plan}', [SubscriptionController::class, 'updatePlan']);
});
