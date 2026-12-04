<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class UserController extends AdminBaseController
{
    public function index(Request $request)
    {
        $q = User::query();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->input('active') === '1') {
            $q->where('is_active', true);
        } elseif ($request->input('active') === '0') {
            $q->where('is_active', false);
        }

        $users = $q->orderByDesc('created_at')->paginate(min(50, max(10, (int) $request->input('per_page', 20))));

        return response()->json(['code' => 200, 'data' => $users]);
    }

    public function show(int $id)
    {
        $user = User::with('Business.Business')->find($id);
        if (! $user) {
            return response()->json(['code' => 404, 'errors' => ['User not found.']], 404);
        }

        return response()->json(['code' => 200, 'data' => $user]);
    }

    public function resetPassword(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'nullable|string|min:8',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $user = User::find($id);
        if (! $user) {
            return response()->json(['code' => 404, 'errors' => ['User not found.']], 404);
        }

        $password = $request->input('password') ?: Str::random(12);
        $user->password = Hash::make($password);
        $user->save();

        $this->audit($request, 'user.reset_password', 'user', $user->id);

        return response()->json([
            'code' => 200,
            'message' => 'Password reset.',
            'temporary_password' => $request->filled('password') ? null : $password,
        ]);
    }

    public function deactivate(Request $request, int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['code' => 404, 'errors' => ['User not found.']], 404);
        }

        $user->is_active = false;
        $user->save();
        $user->tokens()->delete();

        $this->audit($request, 'user.deactivate', 'user', $user->id);

        return response()->json(['code' => 200, 'message' => 'User deactivated.']);
    }

    public function activate(Request $request, int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['code' => 404, 'errors' => ['User not found.']], 404);
        }

        $user->is_active = true;
        $user->save();

        $this->audit($request, 'user.activate', 'user', $user->id);

        return response()->json(['code' => 200, 'message' => 'User activated.']);
    }
}
