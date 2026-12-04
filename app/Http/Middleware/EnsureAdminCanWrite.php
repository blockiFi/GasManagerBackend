<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminCanWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if (! $admin || ! $admin->canWrite()) {
            return response()->json([
                'code' => 403,
                'errors' => ['Read-only admin accounts cannot perform this action.'],
            ], 403);
        }

        return $next($request);
    }
}
