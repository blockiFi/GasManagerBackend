<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminUser;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AdminUserController extends AdminBaseController
{
    public function index()
    {
        $admins = AdminUser::query()->orderBy('name')->get();

        return response()->json(['code' => 200, 'data' => $admins]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:admin_users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:superadmin,admin,support,analyst',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $admin = AdminUser::query()->create($validator->validated());
        $this->audit($request, 'admin.create', 'admin_user', $admin->id);

        return response()->json(['code' => 201, 'data' => $admin], 201);
    }

    public function update(Request $request, int $id)
    {
        $admin = AdminUser::find($id);
        if (! $admin) {
            return response()->json(['code' => 404, 'errors' => ['Admin not found.']], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:100',
            'email' => 'sometimes|email|unique:admin_users,email,'.$admin->id,
            'password' => 'nullable|string|min:8',
            'role' => 'sometimes|in:superadmin,admin,support,analyst',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $data = $validator->validated();
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $admin->fill($data);
        $admin->save();

        $this->audit($request, 'admin.update', 'admin_user', $admin->id);

        return response()->json(['code' => 200, 'data' => $admin]);
    }

    public function destroy(Request $request, int $id)
    {
        $admin = AdminUser::find($id);
        if (! $admin) {
            return response()->json(['code' => 404, 'errors' => ['Admin not found.']], 404);
        }

        if ($admin->id === $this->admin($request)->id) {
            return response()->json(['code' => 400, 'errors' => ['You cannot deactivate your own account.']], 400);
        }

        $admin->is_active = false;
        $admin->save();
        $admin->tokens()->delete();

        $this->audit($request, 'admin.deactivate', 'admin_user', $admin->id);

        return response()->json(['code' => 200, 'message' => 'Admin deactivated.']);
    }
}
