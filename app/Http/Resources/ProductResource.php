<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'image' => $this->image_url,
            'buy_price' => $this->buy_price,
            'sell_price' => $this->sell_price,
            'tax_rate' => $this->tax_rate,
            'margin' => $this->margin,
            'price_with_tax' => $this->price_with_tax,
            'stock_alert_threshold' => $this->stock_alert_threshold,
            'stock_quantity' => $this->stock_quantity,
            'allow_negative_stock' => $this->allow_negative_stock,
            'has_variants' => $this->has_variants,
            'is_active' => $this->is_active,
            'category_id' => $this->category_id,
            'brand_id' => $this->brand_id,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
