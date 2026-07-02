<?php

namespace App\Traits;

use App\Scopes\TenantScope;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            $user = auth()->user();

            if ($user && $user->company_id && !$model->company_id) {
                $model->company_id = $user->company_id;
            }
        });
    }
}
