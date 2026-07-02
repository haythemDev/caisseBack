# Documentation Projet — POS Multi-Activités SaaS

## 1. Présentation

Application de Point de Vente (POS) multi-activités, multi-utilisateurs, fonctionnant en mode SaaS par abonnement. Destinée aux commerces tunisiens (retail, restauration, services).

**Stack technique :**
- Backend : Laravel 12 (PHP 8.3+) — `caisseBack/`
- Frontend : Vue.js 3 (Composition API) + Vite — `caisseFront/`
- Base de données : MySQL 8
- API : REST JSON, authentification Laravel Sanctum
- State : Pinia
- UI : Tailwind CSS 4 + Headless UI
- PDF : barryvdh/laravel-dompdf
- Excel : maatwebsite/excel
- Permissions : spatie/laravel-permission
- Audit : spatie/laravel-activitylog

---

## 2. Installation

### Backend (caisseBack)

```bash
cd caisseBack
cp .env.example .env
# Configurer la base de données dans .env
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder
php artisan storage:link
php artisan serve
```

### Frontend (caisseFront)

```bash
cd caisseFront
npm install
npm run dev
```

Le frontend est configuré avec un proxy Vite : `/api` → `http://localhost:8000`.

### Utilisateur initial

Après le seeding, créer un super admin via Tinker :

```bash
php artisan tinker
```
```php
$user = \App\Models\User::create([
    'name' => 'Super Admin',
    'email' => 'admin@pos.tn',
    'password' => bcrypt('password'),
    'is_active' => true,
]);
$user->assignRole('super_admin');
```

---

## 3. Architecture

### Multi-tenant

- Chaque société (`Company`) est un tenant isolé
- Toutes les tables métier ont une colonne `company_id`
- Le trait `BelongsToTenant` applique automatiquement un `TenantScope` (Global Scope) qui filtre par `company_id` de l'utilisateur authentifié
- Le middleware `EnsureTenantActive` bloque l'accès si l'abonnement est expiré

### Rôles et permissions

| Rôle | Portée |
|------|--------|
| `super_admin` | Plateforme entière (bypass via `Gate::before`) |
| `admin` | Tout au sein de sa société |
| `manager` | Ventes, stock, rapports, clients, fournisseurs |
| `caissier` | Vente rapide, consultation produits/clients |

### Conventions API

- Toutes les routes sous `/api/v1/`
- Réponses JSON normalisées : `{ success, message, data }` via le trait `ApiResponse`
- Pagination systématique (15 items par défaut)
- Validation via Form Requests
- Soft deletes sur toutes les données sensibles
- Montants en `decimal(15,2)` — jamais de float

---

## 4. Modules

### 4.1 Authentification (Phase 1)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| POST | `/api/v1/auth/login` | Connexion (throttle) |
| POST | `/api/v1/auth/logout` | Déconnexion |
| POST | `/api/v1/auth/logout-all` | Révocation tous tokens |
| POST | `/api/v1/auth/forgot-password` | Demande reset password |
| POST | `/api/v1/auth/reset-password` | Reset avec token |
| GET | `/api/v1/me` | Profil utilisateur |
| PUT | `/api/v1/auth/profile` | Mise à jour profil |

**Fichiers clés :**
- `app/Http/Controllers/Api/V1/AuthController.php`
- `app/Http/Requests/Auth/LoginRequest.php`
- `app/Models/User.php` (HasApiTokens, HasRoles, SoftDeletes, LogsActivity)

### 4.2 Abonnements (Phase 2)

**Workflow :**
1. Admin soumet une demande + preuve de paiement → statut `en_attente`
2. Super Admin valide → statut `actif`, dates calculées
3. Scheduler quotidien vérifie expiration automatique
4. Notifications email à J-7 et J-1

**Moyens de paiement supportés :** Espèces, Virement bancaire, Mandat minute (PAS de Stripe/PayPal)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/api/v1/subscription-plans` | Plans publics |
| GET | `/api/v1/subscriptions` | Mes abonnements |
| GET | `/api/v1/subscriptions/current` | Abonnement actif |
| POST | `/api/v1/subscriptions` | Nouvelle demande |
| GET | `/api/v1/admin/subscriptions` | Liste (Super Admin) |
| POST | `/api/v1/admin/subscriptions/{id}/validate` | Valider (Super Admin) |

**Commandes artisan :**
- `CheckExpiredSubscriptions` — Vérifie et suspend les abonnements expirés
- `NotifyExpiringSubscriptions` — Envoie les rappels J-7/J-1

### 4.3 Produits (Phase 3)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET/POST | `/api/v1/products` | CRUD produits |
| GET/PUT/DELETE | `/api/v1/products/{id}` | Détail/modifier/supprimer |
| PATCH | `/api/v1/products/{id}/toggle-active` | Activer/désactiver |
| GET | `/api/v1/products-search` | Recherche rapide |
| GET | `/api/v1/products/{id}/barcode` | Générer code-barre |
| POST | `/api/v1/products/{id}/variants` | Ajouter variante |
| PUT/DELETE | `/api/v1/products/{id}/variants/{vid}` | Modifier/supprimer variante |
| GET/POST | `/api/v1/categories` | CRUD catégories |
| GET/POST | `/api/v1/brands` | CRUD marques |

### 4.4 Stock (Phase 4)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/api/v1/stock` | Liste stock (filtres: search, category_id, stock_status) |
| GET | `/api/v1/stock/alerts` | Produits en alerte stock |
| GET | `/api/v1/stock/{product}` | Détail stock + historique mouvements |
| POST | `/api/v1/stock/entry` | Entrée de stock |
| POST | `/api/v1/stock/exit` | Sortie de stock |
| POST | `/api/v1/stock/adjust` | Ajustement stock |
| GET/POST | `/api/v1/warehouses` | CRUD entrepôts |
| GET/POST | `/api/v1/inventories` | CRUD inventaires |
| POST | `/api/v1/inventories/{id}/complete` | Valider inventaire (ajuste stock auto) |
| POST | `/api/v1/inventories/{id}/cancel` | Annuler inventaire |

**StockService :**
- `addStock()` — Entrée avec coût unitaire
- `removeStock()` — Sortie avec vérification stock négatif (lockForUpdate)
- `adjustStock()` — Ajustement direct
- `transferStock()` — Transfert entre dépôts
- `getLowStockProducts()` — Produits sous le seuil d'alerte

### 4.5 Ventes / POS (Phase 5)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/api/v1/sales` | Historique ventes (filtres: date, statut, caissier, paiement) |
| POST | `/api/v1/sales` | Créer une vente (POS checkout) |
| GET | `/api/v1/sales/{id}` | Détail vente |
| GET | `/api/v1/sales/{id}/ticket` | Données ticket thermique |
| GET | `/api/v1/sales/{id}/invoice` | Télécharger facture PDF |
| POST | `/api/v1/sales/{id}/return` | Retour/avoir |

**Numérotation séquentielle :**
- Tickets : TK-000001, TK-000002...
- Factures : FAC-000001 (générée à la demande)
- Retours : RET-000001

**Modes de paiement vente :** Espèces, Carte, Mobile Money, Crédit client, Mixte

**Retours :**
- Retour partiel ou total
- Validation quantité max retournable (déjà retourné déduit)
- Restauration automatique du stock via StockService

### 4.6 Clients, Fournisseurs, Dépenses (Phase 6)

**Clients :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET/POST | `/api/v1/customers` | CRUD clients |
| GET/PUT/DELETE | `/api/v1/customers/{id}` | Détail/modifier/supprimer |
| GET | `/api/v1/customers/{id}/sales` | Historique achats |
| POST | `/api/v1/customers/{id}/loyalty-points` | Ajouter points fidélité |

**Fournisseurs :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET/POST | `/api/v1/suppliers` | CRUD fournisseurs |
| GET/PUT/DELETE | `/api/v1/suppliers/{id}` | Détail/modifier/supprimer |

**Dépenses :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET/POST | `/api/v1/expenses` | CRUD dépenses |
| GET/PUT/DELETE | `/api/v1/expenses/{id}` | Détail/modifier/supprimer |
| GET | `/api/v1/expense-categories` | Liste catégories dépenses |
| POST | `/api/v1/expense-categories` | Créer catégorie |
| PUT | `/api/v1/expense-categories/{id}` | Modifier catégorie |

### 4.7 Rapports (Phase 7)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/api/v1/reports/sales` | Rapport ventes (CA, par caissier, par paiement, top produits, par jour) |
| GET | `/api/v1/reports/stock` | Rapport stock (valorisation, ruptures, par catégorie) |
| GET | `/api/v1/reports/expenses` | Rapport dépenses (par catégorie, mensuel) |
| GET | `/api/v1/reports/profit` | Rapport bénéfices (marge brute/nette) |
| GET | `/api/v1/reports/sales/pdf` | Export PDF rapport ventes |

Tous les rapports acceptent les filtres `date_from` et `date_to`.

### 4.8 Paramètres (Phase 8)

**Endpoints :**
| Méthode | Route | Description |
|---------|-------|-------------|
| GET | `/api/v1/settings` | Lire paramètres société |
| PUT | `/api/v1/settings/company` | Modifier info société |
| POST | `/api/v1/settings/logo` | Upload logo |
| PUT | `/api/v1/settings/config` | Modifier config (TVA, ticket, fidélité...) |

**Paramètres configurables :**
- Taux TVA par défaut
- Autoriser stock négatif
- Format ticket (80mm/58mm)
- En-tête et pied de page ticket
- Logo sur ticket
- Points fidélité par unité monétaire
- Devise et position du symbole

---

## 5. Structure des fichiers

### Backend (caisseBack)

```
app/
├── Console/Commands/
│   ├── CheckExpiredSubscriptions.php
│   └── NotifyExpiringSubscriptions.php
├── Http/
│   ├── Controllers/Api/V1/
│   │   ├── AuthController.php
│   │   ├── BrandController.php
│   │   ├── CategoryController.php
│   │   ├── CompanyController.php
│   │   ├── CustomerController.php
│   │   ├── ExpenseController.php
│   │   ├── InventoryController.php
│   │   ├── ProductController.php
│   │   ├── ReportController.php
│   │   ├── SaleController.php
│   │   ├── SettingsController.php
│   │   ├── StockController.php
│   │   ├── SubscriptionController.php
│   │   ├── SupplierController.php
│   │   ├── UserController.php
│   │   └── WarehouseController.php
│   ├── Middleware/
│   │   └── EnsureTenantActive.php
│   ├── Requests/
│   │   ├── Auth/ (4 files)
│   │   ├── Customer/ (2 files)
│   │   ├── Expense/ (2 files)
│   │   ├── Sale/ (2 files)
│   │   ├── Stock/ (7 files)
│   │   ├── Supplier/ (2 files)
│   │   └── Subscription/ (2 files)
│   └── Resources/ (18 files)
├── Models/
│   ├── Brand, Category, Company, Customer
│   ├── Expense, ExpenseCategory
│   ├── Inventory, InventoryItem
│   ├── Product, ProductVariant
│   ├── Sale, SaleItem, SalePayment, SaleReturn, SaleReturnItem
│   ├── StockMovement
│   ├── Subscription, SubscriptionPayment, SubscriptionPlan
│   ├── Supplier, User, Warehouse
├── Notifications/
│   ├── SubscriptionExpiringNotification.php
│   └── SubscriptionStatusNotification.php
├── Policies/
│   ├── CompanyPolicy.php
│   └── UserPolicy.php
├── Scopes/
│   └── TenantScope.php
├── Services/
│   ├── SaleService.php
│   └── StockService.php
└── Traits/
    ├── ApiResponse.php
    └── BelongsToTenant.php
```

### Frontend (caisseFront)

```
src/
├── api/axios.ts
├── components/layout/
│   ├── MainLayout.vue
│   └── Sidebar.vue
├── router/index.ts
├── stores/auth.ts
├── types/index.ts
└── views/
    ├── auth/ (3 views)
    ├── companies/ (2 views)
    ├── customers/ (2 views)
    ├── dashboard/ (1 view)
    ├── expenses/ (1 view)
    ├── products/ (4 views)
    ├── reports/ (1 view)
    ├── sales/ (4 views: POS, Liste, Détail, Retour)
    ├── settings/ (1 view)
    ├── stock/ (7 views)
    ├── subscriptions/ (2 views)
    ├── suppliers/ (1 view)
    └── users/ (2 views)
```

---

## 6. Base de données — Modèle

```
companies ──┐
users ──────┤ (company_id)
subscriptions ──┤
subscription_plans
subscription_payments
categories ──┤
brands ──────┤
products ────┤
product_variants ── products
stock_movements ── products, warehouses
warehouses ──┤
inventories ──┤
inventory_items ── inventories, products
sales ──┤
sale_items ── sales, products
sale_payments ── sales
sale_returns ──┤
sale_return_items ── sale_returns, sale_items
customers ──┤
suppliers ──┤
expense_categories ──┤
expenses ── expense_categories
activity_log (spatie)
```

---

## 7. Sécurité

- Authentification via Laravel Sanctum (tokens API)
- Throttle sur login (limite tentatives)
- Validation via Form Requests
- Global Scope tenant pour isolation des données
- Gate::before pour bypass super_admin
- Soft deletes — aucune suppression physique des données sensibles
- Activity logging sur toutes les actions sensibles (spatie/activitylog)
- Hashage bcrypt des mots de passe

---

## 8. Déploiement

### Commandes post-déploiement

```bash
composer install --optimize-autoloader --no-dev
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan storage:link
```

### Scheduler (crontab)

```
* * * * * cd /path/to/caisseBack && php artisan schedule:run >> /dev/null 2>&1
```

Tâches planifiées :
- Vérification quotidienne des abonnements expirés
- Notifications J-7/J-1 avant expiration

---

## 9. Configuration tunisienne

- Devise par défaut : TND (Dinar Tunisien), symbole DT
- TVA par défaut : 19% (configurable par produit)
- Matricule fiscal : champ `tax_number` sur Company et Customer
- Paiement abonnement : espèces, virement bancaire, mandat minute
- Interface en français
- Pas de passerelle de paiement en ligne (adapté au marché tunisien)
