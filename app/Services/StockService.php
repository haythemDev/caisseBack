<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function addStock(
        Product $product,
        int $quantity,
        ?float $unitCost = null,
        string $reason = 'purchase',
        ?string $reference = null,
        ?int $warehouseId = null,
        ?string $notes = null,
        ?int $variantId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $quantity, $unitCost, $reason, $reference, $warehouseId, $notes, $variantId) {
            $product = Product::lockForUpdate()->find($product->id);

            if ($variantId) {
                $variant = ProductVariant::lockForUpdate()->find($variantId);
                $quantityBefore = $variant->stock_quantity;
                $quantityAfter = $quantityBefore + $quantity;
                $variant->update(['stock_quantity' => $quantityAfter]);
            } else {
                $quantityBefore = $product->stock_quantity;
                $quantityAfter = $quantityBefore + $quantity;
                $product->update(['stock_quantity' => $quantityAfter]);
            }

            return StockMovement::create([
                'company_id' => $product->company_id,
                'warehouse_id' => $warehouseId,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'type' => 'entry',
                'reason' => $reason,
                'quantity' => $quantity,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'unit_cost' => $unitCost,
                'total_cost' => $unitCost ? $unitCost * $quantity : null,
                'reference' => $reference,
                'notes' => $notes,
                'user_id' => auth()->id(),
            ]);
        });
    }

    public function removeStock(
        Product $product,
        int $quantity,
        string $reason = 'sale',
        ?string $reference = null,
        ?int $warehouseId = null,
        ?string $notes = null,
        ?int $variantId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $quantity, $reason, $reference, $warehouseId, $notes, $variantId) {
            $product = Product::lockForUpdate()->find($product->id);

            if ($variantId) {
                $variant = ProductVariant::lockForUpdate()->find($variantId);
                $currentStock = $variant->stock_quantity;
            } else {
                $currentStock = $product->stock_quantity;
            }

            if ($currentStock < $quantity && !$product->allow_negative_stock) {
                throw ValidationException::withMessages([
                    'quantity' => ["Stock insuffisant. Stock actuel: {$currentStock}, demandé: {$quantity}"],
                ]);
            }

            $quantityBefore = $currentStock;
            $quantityAfter = $currentStock - $quantity;

            if ($variantId) {
                $variant->update(['stock_quantity' => $quantityAfter]);
            } else {
                $product->update(['stock_quantity' => $quantityAfter]);
            }

            return StockMovement::create([
                'company_id' => $product->company_id,
                'warehouse_id' => $warehouseId,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'type' => 'exit',
                'reason' => $reason,
                'quantity' => -$quantity,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'unit_cost' => null,
                'total_cost' => null,
                'reference' => $reference,
                'notes' => $notes,
                'user_id' => auth()->id(),
            ]);
        });
    }

    public function adjustStock(
        Product $product,
        int $newQuantity,
        ?string $reason = null,
        ?string $notes = null,
        ?int $variantId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $newQuantity, $reason, $notes, $variantId) {
            $product = Product::lockForUpdate()->find($product->id);

            if ($variantId) {
                $variant = ProductVariant::lockForUpdate()->find($variantId);
                $quantityBefore = $variant->stock_quantity;
                $variant->update(['stock_quantity' => $newQuantity]);
            } else {
                $quantityBefore = $product->stock_quantity;
                $product->update(['stock_quantity' => $newQuantity]);
            }

            $difference = $newQuantity - $quantityBefore;

            return StockMovement::create([
                'company_id' => $product->company_id,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'type' => 'adjustment',
                'reason' => $reason ?? 'adjustment',
                'quantity' => $difference,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => auth()->id(),
            ]);
        });
    }

    public function transferStock(
        Product $product,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $quantity,
        ?string $notes = null,
        ?int $variantId = null,
    ): array {
        return DB::transaction(function () use ($product, $fromWarehouseId, $toWarehouseId, $quantity, $notes, $variantId) {
            $product = Product::lockForUpdate()->find($product->id);
            $currentStock = $variantId
                ? ProductVariant::lockForUpdate()->find($variantId)->stock_quantity
                : $product->stock_quantity;

            if ($currentStock < $quantity && !$product->allow_negative_stock) {
                throw ValidationException::withMessages([
                    'quantity' => ["Stock insuffisant pour le transfert. Stock actuel: {$currentStock}"],
                ]);
            }

            $exitMovement = StockMovement::create([
                'company_id' => $product->company_id,
                'warehouse_id' => $fromWarehouseId,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'type' => 'transfer',
                'reason' => 'transfer_out',
                'quantity' => -$quantity,
                'quantity_before' => $currentStock,
                'quantity_after' => $currentStock,
                'notes' => $notes,
                'user_id' => auth()->id(),
            ]);

            $entryMovement = StockMovement::create([
                'company_id' => $product->company_id,
                'warehouse_id' => $toWarehouseId,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'type' => 'transfer',
                'reason' => 'transfer_in',
                'quantity' => $quantity,
                'quantity_before' => $currentStock,
                'quantity_after' => $currentStock,
                'notes' => $notes,
                'user_id' => auth()->id(),
            ]);

            return [$exitMovement, $entryMovement];
        });
    }

    public function getLowStockProducts()
    {
        return Product::lowStock()
            ->with(['category', 'brand'])
            ->orderByRaw('stock_quantity - stock_alert_threshold ASC')
            ->get();
    }
}
