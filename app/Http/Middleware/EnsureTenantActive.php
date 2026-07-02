<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || $user->isSuperAdmin()) {
            return $next($request);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Votre compte a été désactivé.',
            ], 403);
        }

        $company = $user->company;

        if (!$company || !$company->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Votre société a été désactivée.',
            ], 403);
        }

        if (!$company->hasActiveSubscription()) {
            return response()->json([
                'success' => false,
                'message' => 'Votre abonnement a expiré. Veuillez le renouveler.',
                'subscription_expired' => true,
            ], 403);
        }

        return $next($request);
    }
}
