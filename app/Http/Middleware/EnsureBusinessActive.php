<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\Business_User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $next($request);
        }

        if ($business->isSuspended() && ! $this->isImpersonationSession($request)) {
            return response()->json([
                'code' => 423,
                'business_suspended' => true,
                'errors' => ['This business account has been suspended. Please contact support.'],
            ], 423);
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

    private function isImpersonationSession(Request $request): bool
    {
        $token = $request->user()?->currentAccessToken();

        return $token !== null && $token->name === 'impersonation';
    }
}
