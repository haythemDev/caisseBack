<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreWarehouseRequest;
use App\Http\Requests\Stock\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Warehouse::query();

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->boolean('all')) {
            return $this->success(WarehouseResource::collection($query->orderBy('name')->get()));
        }

        $warehouses = $query->orderBy('is_default', 'desc')
            ->orderBy('name')
            ->paginate($request->input('per_page', 15));

        return $this->success(WarehouseResource::collection($warehouses)->response()->getData(true));
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $warehouse = DB::transaction(function () use ($request) {
            $data = $request->validated();

            if (!empty($data['is_default'])) {
                Warehouse::where('is_default', true)->update(['is_default' => false]);
            }

            return Warehouse::create($data);
        });

        return $this->created(new WarehouseResource($warehouse));
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        return $this->success(new WarehouseResource($warehouse));
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): JsonResponse
    {
        DB::transaction(function () use ($request, $warehouse) {
            $data = $request->validated();

            if (!empty($data['is_default'])) {
                Warehouse::where('is_default', true)
                    ->where('id', '!=', $warehouse->id)
                    ->update(['is_default' => false]);
            }

            $warehouse->update($data);
        });

        return $this->success(new WarehouseResource($warehouse->fresh()));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        if ($warehouse->is_default) {
            return $this->error("Impossible de supprimer l'entrepôt par défaut", 422);
        }

        $warehouse->delete();

        return $this->success(null, 'Entrepôt supprimé');
    }
}
