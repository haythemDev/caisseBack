<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subscription_id' => $this->subscription_id,
            'company_id' => $this->company_id,
            'amount' => $this->amount,
            'payment_method' => $this->payment_method,
            'reference' => $this->reference,
            'proof_file' => $this->proof_file ? asset('storage/' . $this->proof_file) : null,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'validated_at' => $this->validated_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
