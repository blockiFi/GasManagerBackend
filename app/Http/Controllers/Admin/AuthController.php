<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminUser;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends AdminBaseController
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $admin = AdminUser::query()->where('email', $request->email)->first();

        if (! $admin || ! $admin->is_active || ! Hash::check($request->password, $admin->password)) {
            return response()->json(['code' => 401, 'errors' => ['Invalid credentials.']], 401);
        }

        $admin->last_login_at = Carbon::now();
        $admin->save();

        $token = $admin->createToken('admin-console')->plainTextToken;

        return response()->json([
            'code' => 200,
            'token' => $token,
            'admin' => $this->adminPayload($admin),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user('admin')?->currentAccessToken()?->delete();

        return response()->json(['code' => 200, 'message' => 'Logged out.']);
    }

    public function me(Request $request)
    {
        $admin = $request->user('admin');
        if (! $admin) {
            return response()->json(['code' => 401, 'errors' => ['Unauthorized.']], 401);
        }

        return response()->json([
            'code' => 200,
            'admin' => $this->adminPayload($admin),
        ]);
    }

    private function adminPayload(AdminUser $admin): array
    {
        return [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => $admin->role,
            'is_active' => $admin->is_active,
            'last_login_at' => $admin->last_login_at,
            'can_write' => $admin->canWrite(),
            'can_manage_admins' => $admin->canManageAdmins(),
            'can_manage_plans' => $admin->canManagePlans(),
            'can_impersonate' => $admin->canImpersonate(),
        ];
    }
}
