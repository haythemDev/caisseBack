<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        $company = auth()->user()->company;
        $company->load('activeSubscription');

        return $this->success(new CompanyResource($company));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'currency_symbol' => ['sometimes', 'string', 'max:10'],
        ]);

        $company = auth()->user()->company;
        $company->update($data);

        return $this->success(new CompanyResource($company));
    }

    public function updateLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $company = auth()->user()->company;

        if ($company->logo) {
            Storage::disk('public')->delete($company->logo);
        }

        $path = $request->file('logo')->store('logos', 'public');
        $company->update(['logo' => $path]);

        return $this->success(new CompanyResource($company));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'default_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'allow_negative_stock' => ['nullable', 'boolean'],
            'ticket_header' => ['nullable', 'string', 'max:500'],
            'ticket_footer' => ['nullable', 'string', 'max:500'],
            'ticket_show_logo' => ['nullable', 'boolean'],
            'ticket_format' => ['nullable', 'in:80mm,58mm'],
            'loyalty_points_per_unit' => ['nullable', 'numeric', 'min:0'],
            'currency_position' => ['nullable', 'in:before,after'],
        ]);

        $company = auth()->user()->company;
        $currentSettings = $company->settings ?? [];
        $company->update(['settings' => array_merge($currentSettings, $data)]);

        return $this->success(new CompanyResource($company));
    }

    public function getSettings(): JsonResponse
    {
        $company = auth()->user()->company;

        return $this->success([
            'company' => new CompanyResource($company),
            'settings' => $company->settings ?? [],
        ]);
    }
}
