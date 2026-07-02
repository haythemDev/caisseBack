<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'company' => new CompanyResource($this->whenLoaded('company')),
            'subscription_plan_id' => $this->subscription_plan_id,
            'subscription_plan' => new SubscriptionPlanResource($this->whenLoaded('subscriptionPlan')),
            'plan' => $this->plan,
            'amount' => $this->amount,
            'status' => $this->status,
            'date_debut' => $this->date_debut?->toDateString(),
            'date_fin' => $this->date_fin?->toDateString(),
            'date_validite' => $this->date_validite?->toDateString(),
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'payment_proof' => $this->payment_proof ? asset('storage/' . $this->payment_proof) : null,
            'notes' => $this->notes,
            'payments' => SubscriptionPaymentResource::collection($this->whenLoaded('payments')),
            'validated_at' => $this->validated_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
