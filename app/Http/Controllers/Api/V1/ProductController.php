<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'brand', 'variants']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('has_variants')) {
            $query->where('has_variants', $request->boolean('has_variants'));
        }

        $sortField = $request->input('sort', 'created_at');
        $sortDir = $request->input('direction', 'desc');
        $allowed = ['name', 'sell_price', 'buy_price', 'created_at', 'stock_alert_threshold'];
        if (in_array($sortField, $allowed)) {
            $query->orderBy($sortField, $sortDir === 'asc' ? 'asc' : 'desc');
        }

        $products = $query->paginate($request->input('per_page', 15));

        return $this->success(ProductResource::collection($products)->response()->getData(true));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = DB::transaction(function () use ($request) {
            $data = $request->validated();

            if ($request->hasFile('image')) {
                $data['image'] = $request->file('image')->store('products', 'public');
            }

            $variants = $data['variants'] ?? [];
            unset($data['variants']);

            $product = Product::create($data);

            if (!empty($variants)) {
                $product->update(['has_variants' => true]);
                foreach ($variants as $variant) {
                    $product->variants()->create($variant);
                }
            }

            return $product;
        });

        $product->load(['category', 'brand', 'variants']);

        return $this->created(new ProductResource($product));
    }

    public function show(Product $product): JsonResponse
    {
        $product->load(['category', 'brand', 'variants']);

        return $this->success(new ProductResource($product));
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        DB::transaction(function () use ($request, $product) {
            $data = $request->validated();

            if ($request->hasFile('image')) {
                if ($product->image) {
                    Storage::disk('public')->delete($product->image);
                }
                $data['image'] = $request->file('image')->store('products', 'public');
            }

            $variants = $data['variants'] ?? null;
            unset($data['variants']);

            $product->update($data);

            if ($variants !== null) {
                $existingIds = collect($variants)->pluck('id')->filter()->toArray();
                $product->variants()->whereNotIn('id', $existingIds)->delete();

                foreach ($variants as $variantData) {
                    if (!empty($variantData['id'])) {
                        $product->variants()->where('id', $variantData['id'])->update($variantData);
                    } else {
                        $product->variants()->create($variantData);
                    }
                }

                $product->update(['has_variants' => $product->variants()->count() > 0]);
            }
        });

        $product->load(['category', 'brand', 'variants']);

        return $this->success(new ProductResource($product->fresh()), 'Produit mis à jour');
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();

        return $this->success(null, 'Produit supprimé');
    }

    public function toggleActive(Product $product): JsonResponse
    {
        $product->update(['is_active' => !$product->is_active]);

        return $this->success(new ProductResource($product->fresh()->load(['category', 'brand'])));
    }

    public function search(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'variants'])
            ->where('is_active', true);

        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(function ($builder) use ($q) {
                $builder->where('name', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%");
            });
        }

        $products = $query->limit(20)->get();

        return $this->success(ProductResource::collection($products));
    }

    public function barcode(Product $product): JsonResponse
    {
        return $this->success([
            'barcode' => $product->barcode,
            'name' => $product->name,
            'sell_price' => $product->sell_price,
            'price_with_tax' => $product->price_with_tax,
        ]);
    }

    public function storeVariant(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'buy_price' => ['nullable', 'numeric', 'min:0'],
            'sell_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $variant = $product->variants()->create($data);
        $product->update(['has_variants' => true]);

        return $this->created(new ProductVariantResource($variant));
    }

    public function updateVariant(Request $request, Product $product, ProductVariant $variant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'buy_price' => ['nullable', 'numeric', 'min:0'],
            'sell_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $variant->update($data);

        return $this->success(new ProductVariantResource($variant->fresh()));
    }

    public function destroyVariant(Product $product, ProductVariant $variant): JsonResponse
    {
        $variant->delete();

        if ($product->variants()->count() === 0) {
            $product->update(['has_variants' => false]);
        }

        return $this->success(null, 'Variante supprimée');
    }
}
