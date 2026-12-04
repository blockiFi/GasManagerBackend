<?php

namespace App\Http\Controllers\Admin;

use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ImpersonationController extends AdminBaseController
{
    public function start(Request $request)
    {
        if (! $this->admin($request)->canImpersonate()) {
            return response()->json(['code' => 403, 'errors' => ['You cannot impersonate users.']], 403);
        }

        $validator = Validator::make($request->all(), [
            'business_id' => 'nullable|exists:businesses,id',
            'user_id' => 'nullable|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if (! $request->filled('business_id') && ! $request->filled('user_id')) {
            return response()->json(['code' => 400, 'errors' => ['Provide business_id or user_id.']], 400);
        }

        $user = $this->resolveImpersonationUser($request);
        if (! $user) {
            return response()->json(['code' => 404, 'errors' => ['User not found for impersonation.']], 404);
        }

        if (! $user->is_active) {
            return response()->json(['code' => 400, 'errors' => ['User account is not active.']], 400);
        }

        $token = $user->createToken('impersonation')->plainTextToken;

        $business = $request->filled('business_id')
            ? Business::find($request->business_id)
            : Business::query()->where('owner_id', $user->id)->first();

        $this->audit($request, 'impersonation.start', 'user', $user->id, [
            'business_id' => $business?->id,
            'user_email' => $user->email,
        ]);

        $tenantUrl = rtrim(env('TENANT_APP_URL', 'http://localhost:5173'), '/');

        return response()->json([
            'code' => 200,
            'token' => $token,
            'redirect_url' => $tenantUrl.'/impersonate',
            'expires_in_minutes' => 60,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'business_id' => $business?->id,
        ]);
    }

    private function resolveImpersonationUser(Request $request): ?User
    {
        if ($request->filled('user_id')) {
            return User::find($request->user_id);
        }

        $business = Business::find($request->business_id);
        if (! $business?->owner_id) {
            return null;
        }

        return User::find($business->owner_id);
    }
}
