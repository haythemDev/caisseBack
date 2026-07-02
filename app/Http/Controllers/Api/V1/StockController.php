<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreStockEntryRequest;
use App\Http\Requests\Stock\StoreStockExitRequest;
use App\Http\Requests\Stock\AdjustStockRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Services\StockService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StockService $stockService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'brand', 'variants'])
            ->where('is_active', true);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->input('stock_status') === 'low') {
            $query->whereColumn('stock_quantity', '<=', 'stock_alert_threshold');
        } elseif ($request->input('stock_status') === 'out') {
            $query->where('stock_quantity', '<=', 0);
        } elseif ($request->input('stock_status') === 'normal') {
            $query->whereColumn('stock_quantity', '>', 'stock_alert_threshold');
        }

        $sortField = $request->input('sort', 'stock_quantity');
        $sortDir = $request->input('direction', 'asc');
        $allowed = ['name', 'stock_quantity', 'stock_alert_threshold', 'created_at'];
        if (in_array($sortField, $allowed)) {
            $query->orderBy($sortField, $sortDir === 'desc' ? 'desc' : 'asc');
        }

        $products = $query->paginate($request->input('per_page', 15));

        return $this->success(ProductResource::collection($products)->response()->getData(true));
    }

    public function show(Product $product, Request $request): JsonResponse
    {
        $product->load(['category', 'brand', 'variants']);

        $movementsQuery = $product->stockMovements()
            ->with(['user', 'warehouse', 'productVariant'])
            ->orderByDesc('created_at');

        if ($request->filled('type')) {
            $movementsQuery->where('type', $request->type);
        }

        $movements = $movementsQuery->paginate($request->input('per_page', 20));

        return $this->success([
            'product' => new ProductResource($product),
            'movements' => StockMovementResource::collection($movements)->response()->getData(true),
        ]);
    }

    public function entry(StoreStockEntryRequest $request): JsonResponse
    {
        $product = Product::findOrFail($request->product_id);

        $movement = $this->stockService->addStock(
            product: $product,
            quantity: $request->quantity,
            unitCost: $request->unit_cost,
            reason: 'purchase',
            reference: $request->reference,
            warehouseId: $request->warehouse_id,
            notes: $request->notes,
            variantId: $request->product_variant_id,
        );

        return $this->created(new StockMovementResource($movement->load(['product', 'user'])));
    }

    public function exit(StoreStockExitRequest $request): JsonResponse
    {
        $product = Product::findOrFail($request->product_id);

        $movement = $this->stockService->removeStock(
            product: $product,
            quantity: $request->quantity,
            reason: $request->reason,
            reference: $request->reference,
            warehouseId: $request->warehouse_id,
            notes: $request->notes,
            variantId: $request->product_variant_id,
        );

        return $this->created(new StockMovementResource($movement->load(['product', 'user'])));
    }

    public function adjust(AdjustStockRequest $request): JsonResponse
    {
        $product = Product::findOrFail($request->product_id);

        $movement = $this->stockService->adjustStock(
            product: $product,
            newQuantity: $request->new_quantity,
            reason: $request->reason,
            notes: $request->notes,
            variantId: $request->product_variant_id,
        );

        return $this->created(new StockMovementResource($movement->load(['product', 'user'])));
    }

    public function alerts(): JsonResponse
    {
        $products = $this->stockService->getLowStockProducts();

        return $this->success(ProductResource::collection($products));
    }
}
