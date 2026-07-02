<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Subscription extends Model
{
    use HasFactory, BelongsToTenant, LogsActivity;

    protected $fillable = [
        'company_id',
        'subscription_plan_id',
        'plan',
        'amount',
        'status',
        'date_debut',
        'date_fin',
        'date_validite',
        'payment_method',
        'payment_reference',
        'payment_proof',
        'notes',
        'validated_by',
        'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'date_validite' => 'date',
            'validated_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'plan', 'date_debut', 'date_fin'])
            ->logOnlyDirty()
            ->useLogName('subscriptions');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'actif' && $this->date_fin && $this->date_fin->isFuture();
    }

    public function isExpiringSoon(int $days = 7): bool
    {
        return $this->status === 'actif'
            && $this->date_fin
            && $this->date_fin->diffInDays(now()) <= $days
            && $this->date_fin->isFuture();
    }
}
