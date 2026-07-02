<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\StoreSubscriptionRequest;
use App\Http\Requests\Subscription\ValidateSubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Http\Resources\SubscriptionPlanResource;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Notifications\SubscriptionStatusNotification;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    use ApiResponse;

    public function plans(): JsonResponse
    {
        $plans = SubscriptionPlan::where('is_active', true)->get();

        return $this->success(SubscriptionPlanResource::collection($plans));
    }

    public function index(Request $request): JsonResponse
    {
        $query = Subscription::with(['subscriptionPlan', 'payments'])
            ->where('company_id', $request->user()->company_id)
            ->orderByDesc('created_at');

        $subscriptions = $query->paginate($request->input('per_page', 10));

        return $this->success(
            SubscriptionResource::collection($subscriptions)->response()->getData(true)
        );
    }

    public function current(Request $request): JsonResponse
    {
        $subscription = Subscription::with(['subscriptionPlan', 'payments'])
            ->where('company_id', $request->user()->company_id)
            ->where('status', 'actif')
            ->latest('date_fin')
            ->first();

        if (!$subscription) {
            return $this->success(null, 'Aucun abonnement actif');
        }

        return $this->success(new SubscriptionResource($subscription));
    }

    public function store(StoreSubscriptionRequest $request): JsonResponse
    {
        $plan = SubscriptionPlan::findOrFail($request->subscription_plan_id);
        $companyId = $request->user()->company_id;

        $pendingExists = Subscription::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'en_attente')
            ->exists();

        if ($pendingExists) {
            return $this->error('Vous avez déjà une demande d\'abonnement en attente.', 422);
        }

        return DB::transaction(function () use ($request, $plan, $companyId) {
            $subscription = Subscription::withoutGlobalScopes()->create([
                'company_id' => $companyId,
                'subscription_plan_id' => $plan->id,
                'plan' => $plan->billing_cycle,
                'amount' => $plan->price,
                'status' => 'en_attente',
                'payment_method' => $request->payment_method,
                'payment_reference' => $request->payment_reference,
                'notes' => $request->notes,
            ]);

            $proofPath = null;
            if ($request->hasFile('payment_proof')) {
                $proofPath = $request->file('payment_proof')
                    ->store('subscription-proofs', 'public');
                $subscription->update(['payment_proof' => $proofPath]);
            }

            SubscriptionPayment::withoutGlobalScopes()->create([
                'subscription_id' => $subscription->id,
                'company_id' => $companyId,
                'amount' => $plan->price,
                'payment_method' => $request->payment_method,
                'reference' => $request->payment_reference,
                'proof_file' => $proofPath,
                'status' => 'en_attente',
            ]);

            activity('subscriptions')
                ->performedOn($subscription)
                ->causedBy($request->user())
                ->log('Demande d\'abonnement soumise');

            return $this->created(
                new SubscriptionResource($subscription->load('subscriptionPlan')),
                'Demande d\'abonnement soumise avec succès'
            );
        });
    }

    // --- Super Admin endpoints ---

    public function adminIndex(Request $request): JsonResponse
    {
        $query = Subscription::withoutGlobalScopes()
            ->with(['company', 'subscriptionPlan', 'payments']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }

        $subscriptions = $query->orderByDesc('created_at')
            ->paginate($request->input('per_page', 15));

        return $this->success(
            SubscriptionResource::collection($subscriptions)->response()->getData(true)
        );
    }

    public function adminShow(Subscription $subscription): JsonResponse
    {
        $subscription = Subscription::withoutGlobalScopes()
            ->with(['company', 'subscriptionPlan', 'payments.validator'])
            ->findOrFail($subscription->id);

        return $this->success(new SubscriptionResource($subscription));
    }

    public function validate(ValidateSubscriptionRequest $request, Subscription $subscription): JsonResponse
    {
        $subscription = Subscription::withoutGlobalScopes()->findOrFail($subscription->id);

        if ($subscription->status !== 'en_attente') {
            return $this->error('Seules les demandes en attente peuvent être traitées.', 422);
        }

        return DB::transaction(function () use ($request, $subscription) {
            $action = $request->action;

            if ($action === 'validate') {
                $now = now();
                $durationDays = $subscription->subscriptionPlan
                    ? $subscription->subscriptionPlan->duration_days
                    : ($subscription->plan === 'annual' ? 365 : 30);

                $subscription->update([
                    'status' => 'actif',
                    'date_debut' => $now,
                    'date_fin' => $now->copy()->addDays($durationDays),
                    'date_validite' => $now->copy()->addDays($durationDays),
                    'validated_by' => $request->user()->id,
                    'validated_at' => $now,
                ]);

                $subscription->payments()
                    ->where('status', 'en_attente')
                    ->update([
                        'status' => 'valide',
                        'validated_by' => $request->user()->id,
                        'validated_at' => $now,
                    ]);

                activity('subscriptions')
                    ->performedOn($subscription)
                    ->causedBy($request->user())
                    ->log('Abonnement validé');

                // Notifier les admins de la société
                $subscription->company->users()
                    ->where('is_active', true)
                    ->role(['admin'])
                    ->get()
                    ->each(fn($user) => $user->notify(new SubscriptionStatusNotification($subscription, 'validated')));

                return $this->success(
                    new SubscriptionResource($subscription->fresh()->load('company', 'subscriptionPlan')),
                    'Abonnement validé avec succès'
                );
            }

            // Reject
            $subscription->update([
                'status' => 'annule',
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
                'notes' => $request->rejection_reason,
            ]);

            $subscription->payments()
                ->where('status', 'en_attente')
                ->update([
                    'status' => 'rejete',
                    'rejection_reason' => $request->rejection_reason,
                    'validated_by' => $request->user()->id,
                    'validated_at' => now(),
                ]);

            activity('subscriptions')
                ->performedOn($subscription)
                ->causedBy($request->user())
                ->withProperties(['reason' => $request->rejection_reason])
                ->log('Abonnement rejeté');

            // Notifier les admins de la société
            $subscription->load('company.users');
            $subscription->company->users()
                ->where('is_active', true)
                ->role(['admin'])
                ->get()
                ->each(fn($user) => $user->notify(
                    new SubscriptionStatusNotification($subscription, 'rejected', $request->rejection_reason)
                ));

            return $this->success(
                new SubscriptionResource($subscription->fresh()->load('company', 'subscriptionPlan')),
                'Abonnement rejeté'
            );
        });
    }

    // Super Admin: gestion des plans
    public function storePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $plan = SubscriptionPlan::create($data);

        return $this->created(new SubscriptionPlanResource($plan));
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'duration_days' => ['sometimes', 'integer', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $plan->update($data);

        return $this->success(new SubscriptionPlanResource($plan->fresh()), 'Plan mis à jour');
    }
}
