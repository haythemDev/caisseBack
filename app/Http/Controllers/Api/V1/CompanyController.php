<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Company::withCount('users')->with('activeSubscription');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $companies = $query->orderBy('name')->paginate($request->input('per_page', 15));

        return $this->success(CompanyResource::collection($companies)->response()->getData(true));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'currency_symbol' => ['sometimes', 'string', 'max:5'],
        ]);

        $company = Company::create($data);

        activity('companies')
            ->performedOn($company)
            ->causedBy($request->user())
            ->log('Société créée');

        return $this->created(new CompanyResource($company));
    }

    public function show(Company $company): JsonResponse
    {
        $company->loadCount('users')->load('activeSubscription');

        return $this->success(new CompanyResource($company));
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tax_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'currency_symbol' => ['sometimes', 'string', 'max:5'],
            'logo' => ['sometimes', 'nullable', 'image', 'max:2048'],
        ]);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $company->update($data);

        return $this->success(new CompanyResource($company->fresh()), 'Société mise à jour');
    }

    public function destroy(Company $company): JsonResponse
    {
        $company->delete();

        return $this->success(null, 'Société supprimée');
    }

    public function toggleActive(Request $request, Company $company): JsonResponse
    {
        $company->update(['is_active' => !$company->is_active]);

        if (!$company->is_active) {
            $company->users()->update(['is_active' => false]);
            User::where('company_id', $company->id)->each(function ($user) {
                $user->tokens()->delete();
            });
        }

        $status = $company->is_active ? 'activée' : 'désactivée';

        return $this->success(new CompanyResource($company->fresh()), "Société {$status}");
    }

    public function users(Company $company, Request $request): JsonResponse
    {
        $users = $company->users()
            ->with('roles')
            ->orderBy('name')
            ->paginate($request->input('per_page', 15));

        return $this->success(UserResource::collection($users)->response()->getData(true));
    }
}
