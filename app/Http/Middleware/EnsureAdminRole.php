<?php

namespace App\Http\Middleware;

use App\Models\AdminUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * @param  string  ...$roles  Allowed admin roles (empty = any authenticated admin)
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');

        if (! $admin || ! $admin->is_active) {
            return response()->json([
                'code' => 401,
                'errors' => ['Unauthorized.'],
            ], 401);
        }

        if ($roles !== [] && ! in_array($admin->role, $roles, true)) {
            return response()->json([
                'code' => 403,
                'errors' => ['Insufficient admin privileges.'],
            ], 403);
        }

        return $next($request);
    }
}
