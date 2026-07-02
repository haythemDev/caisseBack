<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('subscriptions.view') || $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'subscription_plan_id' => ['required', 'exists:subscription_plans,id'],
            'payment_method' => ['required', 'in:especes,virement,mandat'],
            'payment_reference' => ['required_unless:payment_method,especes', 'nullable', 'string', 'max:255'],
            'payment_proof' => ['required_unless:payment_method,especes', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_proof.required_unless' => 'Le justificatif est obligatoire pour un virement ou mandat.',
            'payment_reference.required_unless' => 'La référence est obligatoire pour un virement ou mandat.',
        ];
    }
}
