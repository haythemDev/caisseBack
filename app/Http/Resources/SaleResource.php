<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sale_number' => $this->sale_number,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'subtotal' => $this->subtotal,
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,
            'discount_amount' => $this->discount_amount,
            'tax_amount' => $this->tax_amount,
            'total' => $this->total,
            'payment_method' => $this->payment_method,
            'amount_paid' => $this->amount_paid,
            'change_amount' => $this->change_amount,
            'notes' => $this->notes,
            'sale_date' => $this->sale_date?->toISOString(),
            'client_id' => $this->client_id,
            'warehouse_id' => $this->warehouse_id,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'payments' => SalePaymentResource::collection($this->whenLoaded('payments')),
            'returns' => SaleReturnResource::collection($this->whenLoaded('returns')),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
