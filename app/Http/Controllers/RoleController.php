<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\BusinessRole;
use App\Models\BusinessRolePermission;
use App\Models\BusinessUserRole;
use App\Models\Location;
use App\Services\PermissionService;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Validator;

class RoleController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $roles = BusinessRole::query()
            ->where('business_id', $request->business_id)
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->map(fn (BusinessRole $role) => $this->formatRole($role));

        return response()->json(['code' => 200, 'data' => $roles], 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'permissions' => 'required|array|min:1',
            'permissions.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $permissionKeys = $this->sanitizePermissionKeys($request->permissions);
        if ($permissionKeys === []) {
            return response()->json(['code' => 400, 'errors' => ['At least one valid permission is required.']], 400);
        }

        if (BusinessRole::where('business_id', $request->business_id)->where('name', $request->name)->exists()) {
            return response()->json(['code' => 400, 'errors' => ['A role with this name already exists.']], 400);
        }

        $role = DB::transaction(function () use ($request, $permissionKeys) {
            $role = BusinessRole::create([
                'business_id' => (string) $request->business_id,
                'name' => $request->name,
                'description' => $request->description,
                'is_system' => false,
            ]);

            foreach ($permissionKeys as $key) {
                BusinessRolePermission::create([
                    'role_id' => $role->id,
                    'permission_key' => $key,
                ]);
            }

            return $role->load('permissions');
        });

        return response()->json([
            'code' => 200,
            'message' => 'Role created successfully.',
            'data' => $this->formatRole($role),
        ], 200);
    }

    public function update(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'name' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:500',
            'permissions' => 'sometimes|required|array|min:1',
            'permissions.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $role = BusinessRole::where('id', $id)
            ->where('business_id', $request->business_id)
            ->first();

        if (! $role) {
            return response()->json(['code' => 404, 'errors' => ['Role not found.']], 404);
        }

        try {
            DB::transaction(function () use ($request, $role) {
                if ($request->filled('name') && $request->name !== $role->name) {
                    if (BusinessRole::where('business_id', $role->business_id)->where('name', $request->name)->where('id', '!=', $role->id)->exists()) {
                        throw new \RuntimeException('duplicate_name');
                    }
                    $role->name = $request->name;
                }

                if ($request->has('description')) {
                    $role->description = $request->description;
                }

                $role->save();

                if ($request->has('permissions')) {
                    $permissionKeys = $this->sanitizePermissionKeys($request->permissions);
                    if ($permissionKeys === []) {
                        throw new \RuntimeException('invalid_permissions');
                    }

                    BusinessRolePermission::where('role_id', $role->id)->delete();
                    foreach ($permissionKeys as $key) {
                        BusinessRolePermission::create([
                            'role_id' => $role->id,
                            'permission_key' => $key,
                        ]);
                    }
                }
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'duplicate_name') {
                return response()->json(['code' => 400, 'errors' => ['A role with this name already exists.']], 400);
            }
            if ($e->getMessage() === 'invalid_permissions') {
                return response()->json(['code' => 400, 'errors' => ['At least one valid permission is required.']], 400);
            }
            throw $e;
        }

        $role->refresh()->load('permissions');

        return response()->json([
            'code' => 200,
            'message' => 'Role updated successfully.',
            'data' => $this->formatRole($role),
        ], 200);
    }

    public function destroy(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $role = BusinessRole::where('id', $id)
            ->where('business_id', $request->business_id)
            ->first();

        if (! $role) {
            return response()->json(['code' => 404, 'errors' => ['Role not found.']], 404);
        }

        if ($role->is_system) {
            return response()->json(['code' => 403, 'errors' => ['System roles cannot be deleted.']], 403);
        }

        $role->delete();

        return response()->json(['code' => 200, 'message' => 'Role deleted successfully.'], 200);
    }

    public function assignToUser(Request $request, string $userId)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'role_id' => 'required|exists:business_roles,id',
            'location_id' => 'nullable|exists:locations,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $role = BusinessRole::where('id', $request->role_id)
            ->where('business_id', $request->business_id)
            ->first();

        if (! $role) {
            return response()->json(['code' => 404, 'errors' => ['Role not found for this business.']], 404);
        }

        $membership = Business_User::where('business_id', $request->business_id)
            ->where('user_id', $userId)
            ->first();

        if (! $membership) {
            return response()->json(['code' => 400, 'errors' => ['User is not a member of this business.']], 400);
        }

        $business = Business::find($request->business_id);
        if ($business && (string) $business->owner_id === (string) $userId) {
            return response()->json(['code' => 400, 'errors' => ['The business owner does not need role assignments.']], 400);
        }

        if ($request->filled('location_id')) {
            $location = Location::where('id', $request->location_id)
                ->where('business_id', $request->business_id)
                ->first();

            if (! $location) {
                return response()->json(['code' => 400, 'errors' => ['Invalid location for this business.']], 400);
            }
        }

        $existsQuery = BusinessUserRole::query()
            ->where('user_id', $userId)
            ->where('business_id', $request->business_id)
            ->where('role_id', $request->role_id);

        if ($request->filled('location_id')) {
            $existsQuery->where('location_id', $request->location_id);
        } else {
            $existsQuery->whereNull('location_id');
        }

        if ($existsQuery->exists()) {
            return response()->json(['code' => 400, 'errors' => ['This role is already assigned to the user.']], 400);
        }

        $assignment = BusinessUserRole::create([
            'user_id' => (string) $userId,
            'business_id' => (string) $request->business_id,
            'role_id' => $role->id,
            'location_id' => $request->location_id ? (string) $request->location_id : null,
        ]);

        $assignment->load('role');

        return response()->json([
            'code' => 200,
            'message' => 'Role assigned successfully.',
            'data' => [
                'assignment_id' => $assignment->id,
                'role_id' => $assignment->role_id,
                'name' => $assignment->role?->name,
                'location_id' => $assignment->location_id,
            ],
        ], 200);
    }

    public function revokeFromUser(Request $request, string $userId, int $assignmentId)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        if ($denied = $this->denyUnlessOwner($request)) {
            return $denied;
        }

        $assignment = BusinessUserRole::where('id', $assignmentId)
            ->where('user_id', $userId)
            ->where('business_id', $request->business_id)
            ->first();

        if (! $assignment) {
            return response()->json(['code' => 404, 'errors' => ['Role assignment not found.']], 404);
        }

        $assignment->delete();

        return response()->json(['code' => 200, 'message' => 'Role assignment removed.'], 200);
    }

    public function permissionKeys()
    {
        return response()->json([
            'code' => 200,
            'data' => [
                'keys' => $this->permissionService->allCapabilityKeys(),
                'location_scoped' => config('permissions.location_scoped', []),
            ],
        ], 200);
    }

    private function denyUnlessOwner(Request $request): ?\Illuminate\Http\JsonResponse
    {
        if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
            return $denied;
        }

        $business = Business::find($request->business_id);
        if (! $business || (string) $business->owner_id !== (string) Auth::user()->id) {
            return response()->json([
                'code' => 403,
                'errors' => ['Only the business owner can manage roles.'],
            ], 403);
        }

        return null;
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function sanitizePermissionKeys(array $permissions): array
    {
        $allowed = $this->permissionService->allCapabilityKeys();

        return array_values(array_unique(array_intersect($permissions, $allowed)));
    }

    private function formatRole(BusinessRole $role): array
    {
        return [
            'id' => $role->id,
            'business_id' => $role->business_id,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions->pluck('permission_key')->values()->all(),
            'created_at' => $role->created_at,
            'updated_at' => $role->updated_at,
        ];
    }
}
