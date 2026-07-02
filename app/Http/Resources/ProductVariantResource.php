<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'name' => $this->name,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'buy_price' => $this->buy_price,
            'sell_price' => $this->sell_price,
            'stock_quantity' => $this->stock_quantity,
            'is_active' => $this->is_active,
        ];
    }
}
