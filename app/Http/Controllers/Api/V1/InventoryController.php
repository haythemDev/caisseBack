<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreInventoryRequest;
use App\Http\Requests\Stock\UpdateInventoryItemsRequest;
use App\Http\Resources\InventoryResource;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Services\StockService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StockService $stockService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Inventory::with(['user', 'warehouse'])
            ->withCount('items');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $inventories = $query->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->success(InventoryResource::collection($inventories)->response()->getData(true));
    }

    public function store(StoreInventoryRequest $request): JsonResponse
    {
        $inventory = DB::transaction(function () use ($request) {
            $companyId = auth()->user()->company_id;
            $count = Inventory::withoutGlobalScopes()->where('company_id', $companyId)->count();

            $inventory = Inventory::create([
                'company_id' => $companyId,
                'warehouse_id' => $request->warehouse_id,
                'reference' => 'INV-' . str_pad($count + 1, 6, '0', STR_PAD_LEFT),
                'status' => 'in_progress',
                'started_at' => now(),
                'notes' => $request->notes,
                'user_id' => auth()->id(),
            ]);

            $products = Product::where('is_active', true)->get();

            foreach ($products as $product) {
                if ($product->has_variants) {
                    foreach ($product->variants()->where('is_active', true)->get() as $variant) {
                        InventoryItem::create([
                            'inventory_id' => $inventory->id,
                            'product_id' => $product->id,
                            'product_variant_id' => $variant->id,
                            'system_quantity' => $variant->stock_quantity,
                        ]);
                    }
                } else {
                    InventoryItem::create([
                        'inventory_id' => $inventory->id,
                        'product_id' => $product->id,
                        'system_quantity' => $product->stock_quantity,
                    ]);
                }
            }

            return $inventory;
        });

        $inventory->load(['items.product', 'items.productVariant', 'user', 'warehouse']);

        return $this->created(new InventoryResource($inventory));
    }

    public function show(Inventory $inventory): JsonResponse
    {
        $inventory->load(['items.product', 'items.productVariant', 'user', 'warehouse']);

        return $this->success(new InventoryResource($inventory));
    }

    public function update(UpdateInventoryItemsRequest $request, Inventory $inventory): JsonResponse
    {
        if ($inventory->status !== 'in_progress') {
            return $this->error("Cet inventaire n'est plus modifiable", 422);
        }

        DB::transaction(function () use ($request) {
            foreach ($request->items as $itemData) {
                InventoryItem::where('id', $itemData['id'])->update([
                    'physical_quantity' => $itemData['physical_quantity'],
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }
        });

        $inventory->load(['items.product', 'items.productVariant', 'user', 'warehouse']);

        return $this->success(new InventoryResource($inventory->fresh()));
    }

    public function complete(Inventory $inventory): JsonResponse
    {
        if ($inventory->status !== 'in_progress') {
            return $this->error("Cet inventaire ne peut pas être complété", 422);
        }

        $uncountedItems = $inventory->items()->whereNull('physical_quantity')->count();
        if ($uncountedItems > 0) {
            return $this->error("{$uncountedItems} produit(s) n'ont pas encore été comptés", 422);
        }

        DB::transaction(function () use ($inventory) {
            $inventory->items()->with(['product', 'productVariant'])->each(function (InventoryItem $item) {
                $discrepancy = $item->physical_quantity - $item->system_quantity;
                if ($discrepancy === 0) {
                    return;
                }

                $this->stockService->adjustStock(
                    product: $item->product,
                    newQuantity: $item->physical_quantity,
                    reason: 'inventory',
                    notes: "Ajustement inventaire - Écart: {$discrepancy}",
                    variantId: $item->product_variant_id,
                );
            });

            $inventory->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        });

        $inventory->load(['items.product', 'items.productVariant', 'user', 'warehouse']);

        return $this->success(new InventoryResource($inventory->fresh()));
    }

    public function cancel(Inventory $inventory): JsonResponse
    {
        if (!in_array($inventory->status, ['draft', 'in_progress'])) {
            return $this->error("Cet inventaire ne peut pas être annulé", 422);
        }

        $inventory->update(['status' => 'cancelled']);

        return $this->success(new InventoryResource($inventory->fresh()));
    }
}
