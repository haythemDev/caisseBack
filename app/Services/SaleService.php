<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private StockService $stockService,
    ) {}

    public function createSale(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            $companyId = auth()->user()->company_id;

            $items = $this->calculateItems($data['items']);
            $subtotal = collect($items)->sum('subtotal');
            $taxAmount = collect($items)->sum('tax_amount');

            $discountType = $data['discount_type'] ?? null;
            $discountValue = $data['discount_value'] ?? 0;
            $discountAmount = $this->calculateDiscount($subtotal, $discountType, $discountValue);

            $total = round($subtotal - $discountAmount + $taxAmount, 2);
            $amountPaid = $data['amount_paid'];
            $changeAmount = max(0, round($amountPaid - $total, 2));

            if ($amountPaid < $total && $data['payment_method'] !== 'client_credit') {
                throw ValidationException::withMessages([
                    'amount_paid' => ["Montant payé insuffisant. Total: {$total}, payé: {$amountPaid}"],
                ]);
            }

            $sale = Sale::create([
                'company_id' => $companyId,
                'user_id' => auth()->id(),
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'sale_number' => $this->generateSaleNumber($companyId),
                'client_id' => $data['client_id'] ?? null,
                'status' => 'completed',
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'payment_method' => $data['payment_method'],
                'amount_paid' => $amountPaid,
                'change_amount' => $changeAmount,
                'notes' => $data['notes'] ?? null,
                'sale_date' => now(),
            ]);

            foreach ($items as $item) {
                $sale->items()->create($item);

                $product = Product::find($item['product_id']);
                $this->stockService->removeStock(
                    product: $product,
                    quantity: $item['quantity'],
                    reason: 'sale',
                    reference: $sale->sale_number,
                    warehouseId: $data['warehouse_id'] ?? null,
                    variantId: $item['product_variant_id'] ?? null,
                );
            }

            if ($data['payment_method'] === 'mixed' && !empty($data['payments'])) {
                foreach ($data['payments'] as $payment) {
                    $sale->payments()->create($payment);
                }
            } else {
                $sale->payments()->create([
                    'payment_method' => $data['payment_method'] === 'mixed' ? 'cash' : $data['payment_method'],
                    'amount' => $amountPaid,
                    'reference' => $data['payment_reference'] ?? null,
                ]);
            }

            return $sale;
        });
    }

    public function processReturn(Sale $sale, array $returnItems, string $reason): SaleReturn
    {
        return DB::transaction(function () use ($sale, $returnItems, $reason) {
            $companyId = auth()->user()->company_id;
            $totalAmount = 0;

            $saleReturn = SaleReturn::create([
                'company_id' => $companyId,
                'sale_id' => $sale->id,
                'user_id' => auth()->id(),
                'return_number' => $this->generateReturnNumber($companyId),
                'reason' => $reason,
                'total_amount' => 0,
                'status' => 'completed',
            ]);

            foreach ($returnItems as $returnItem) {
                $saleItem = SaleItem::findOrFail($returnItem['sale_item_id']);

                $alreadyReturned = SaleReturnItem::whereHas('saleReturn', function ($q) use ($sale) {
                    $q->where('sale_id', $sale->id);
                })->where('sale_item_id', $saleItem->id)->sum('quantity');

                $maxReturnable = $saleItem->quantity - $alreadyReturned;
                if ($returnItem['quantity'] > $maxReturnable) {
                    throw ValidationException::withMessages([
                        'items' => ["Quantité de retour dépasse le maximum retournable ({$maxReturnable}) pour {$saleItem->product_name}"],
                    ]);
                }

                $itemTotal = round($returnItem['quantity'] * $saleItem->unit_price, 2);
                $totalAmount += $itemTotal;

                SaleReturnItem::create([
                    'sale_return_id' => $saleReturn->id,
                    'sale_item_id' => $saleItem->id,
                    'quantity' => $returnItem['quantity'],
                    'unit_price' => $saleItem->unit_price,
                    'total' => $itemTotal,
                ]);

                $product = Product::find($saleItem->product_id);
                $this->stockService->addStock(
                    product: $product,
                    quantity: $returnItem['quantity'],
                    reason: 'return',
                    reference: $saleReturn->return_number,
                    variantId: $saleItem->product_variant_id,
                );
            }

            $saleReturn->update(['total_amount' => $totalAmount]);

            $allReturned = $sale->items->every(function ($item) use ($sale) {
                $returned = SaleReturnItem::whereHas('saleReturn', function ($q) use ($sale) {
                    $q->where('sale_id', $sale->id);
                })->where('sale_item_id', $item->id)->sum('quantity');
                return $returned >= $item->quantity;
            });

            $sale->update(['status' => $allReturned ? 'returned' : 'partially_returned']);

            return $saleReturn;
        });
    }

    public function generateTicketData(Sale $sale): array
    {
        $sale->load(['items', 'user', 'company']);
        $company = $sale->company;

        return [
            'company_name' => $company->name,
            'company_address' => $company->address,
            'company_phone' => $company->phone,
            'sale_number' => $sale->sale_number,
            'date' => $sale->sale_date->format('d/m/Y H:i'),
            'cashier' => $sale->user->name,
            'items' => $sale->items->map(fn($item) => [
                'name' => $item->product_name,
                'qty' => $item->quantity,
                'price' => $item->unit_price,
                'total' => $item->total,
            ])->toArray(),
            'subtotal' => $sale->subtotal,
            'discount' => $sale->discount_amount,
            'tax' => $sale->tax_amount,
            'total' => $sale->total,
            'paid' => $sale->amount_paid,
            'change' => $sale->change_amount,
            'payment_method' => $sale->payment_method,
        ];
    }

    private function calculateItems(array $items): array
    {
        $calculated = [];

        foreach ($items as $item) {
            $product = Product::findOrFail($item['product_id']);
            $unitPrice = $item['unit_price'] ?? $product->sell_price;
            $quantity = $item['quantity'];
            $subtotal = round($unitPrice * $quantity, 2);

            $discountType = $item['discount_type'] ?? null;
            $discountValue = $item['discount_value'] ?? 0;
            $discountAmount = $this->calculateDiscount($subtotal, $discountType, $discountValue);

            $taxableAmount = $subtotal - $discountAmount;
            $taxRate = $product->tax_rate;
            $taxAmount = round($taxableAmount * $taxRate / 100, 2);
            $total = round($taxableAmount + $taxAmount, 2);

            $calculated[] = [
                'product_id' => $product->id,
                'product_variant_id' => $item['product_variant_id'] ?? null,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'discount_amount' => $discountAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'subtotal' => $subtotal,
                'total' => $total,
            ];
        }

        return $calculated;
    }

    private function calculateDiscount(float $amount, ?string $type, float $value): float
    {
        if (!$type || $value <= 0) return 0;

        if ($type === 'percentage') {
            return round($amount * min($value, 100) / 100, 2);
        }

        return round(min($value, $amount), 2);
    }

    public function generateSaleNumber(int $companyId): string
    {
        $count = Sale::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->count();

        return 'TK-' . str_pad($count + 1, 6, '0', STR_PAD_LEFT);
    }

    public function generateInvoiceNumber(int $companyId): string
    {
        $count = Sale::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNotNull('invoice_number')
            ->count();

        return 'FAC-' . str_pad($count + 1, 6, '0', STR_PAD_LEFT);
    }

    private function generateReturnNumber(int $companyId): string
    {
        $count = SaleReturn::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->count();

        return 'RET-' . str_pad($count + 1, 6, '0', STR_PAD_LEFT);
    }
}
