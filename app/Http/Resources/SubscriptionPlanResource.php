<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'billing_cycle' => $this->billing_cycle,
            'price' => $this->price,
            'duration_days' => $this->duration_days,
            'description' => $this->description,
            'is_active' => $this->is_active,
        ];
    }
}
