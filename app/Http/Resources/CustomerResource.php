<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'tax_number' => $this->tax_number,
            'credit_limit' => $this->credit_limit,
            'credit_balance' => $this->credit_balance,
            'loyalty_points' => $this->loyalty_points,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'sales_count' => $this->whenCounted('sales'),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
