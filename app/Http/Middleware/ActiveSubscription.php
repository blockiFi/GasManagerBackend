<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\Business_User;
use App\Services\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ActiveSubscription
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $next($request);
        }

        $subscription = $this->subscriptionService->ensureForBusiness($business);

        if (! $subscription->hasAccess()) {
            return response()->json([
                'code' => 402,
                'subscription_required' => true,
                'errors' => ['Your subscription has expired. Please subscribe to continue using Pump Master.'],
                'subscription' => [
                    'status' => $subscription->status,
                    'trial_ends_at' => $subscription->trial_ends_at,
                    'current_period_end' => $subscription->current_period_end,
                ],
            ], 402);
        }

        if ($request->filled('location_id') && $this->subscriptionService->isLocationLocked($business, $request->location_id)) {
            return response()->json([
                'code' => 403,
                'location_locked' => true,
                'errors' => ['This location is locked on your current plan. Upgrade your subscription to manage it.'],
            ], 403);
        }

        return $next($request);
    }

    private function resolveBusiness(Request $request): ?Business
    {
        if ($request->filled('business_id')) {
            return Business::find($request->business_id);
        }

        $user = $request->user();
        if (! $user) {
            return null;
        }

        $membership = Business_User::query()
            ->where('user_id', '=', $user->id)
            ->first();

        if (! $membership) {
            return null;
        }

        return Business::find($membership->business_id);
    }
}
