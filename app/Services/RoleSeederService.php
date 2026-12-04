<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\BusinessRole;
use App\Models\BusinessRolePermission;
use App\Models\BusinessUserRole;
use App\Models\Location;
use Illuminate\Support\Facades\DB;

class RoleSeederService
{
    /**
     * Seed default system roles for a business.
     *
     * @return array<string, BusinessRole> keyed by role name
     */
    public function seedDefaultRoles(Business $business): array
    {
        $roles = [];
        $definitions = config('permissions.default_roles', []);

        foreach ($definitions as $definition) {
            $existing = BusinessRole::query()
                ->where('business_id', $business->id)
                ->where('name', $definition['name'])
                ->first();

            if ($existing) {
                $roles[$definition['name']] = $existing;

                continue;
            }

            $role = BusinessRole::create([
                'business_id' => (string) $business->id,
                'name' => $definition['name'],
                'description' => $definition['description'] ?? null,
                'is_system' => (bool) ($definition['is_system'] ?? false),
            ]);

            $permissionKeys = $this->resolvePermissionKeys($definition['permissions'] ?? []);
            foreach ($permissionKeys as $key) {
                BusinessRolePermission::create([
                    'role_id' => $role->id,
                    'permission_key' => $key,
                ]);
            }

            $roles[$definition['name']] = $role->load('permissions');
        }

        return $roles;
    }

    /**
     * Assign default roles to existing business members (migration helper).
     */
    public function migrateExistingMembers(Business $business): void
    {
        $roles = $this->seedDefaultRoles($business);
        $locationManagerRole = $roles['Location Manager'] ?? null;
        $staffRole = $roles['Staff'] ?? null;

        if (! $locationManagerRole || ! $staffRole) {
            return;
        }

        $members = Business_User::query()
            ->where('business_id', $business->id)
            ->get();

        foreach ($members as $member) {
            if ((string) $business->owner_id === (string) $member->user_id) {
                continue;
            }

            $managedLocations = Location::query()
                ->where('business_id', $business->id)
                ->where('manager_id', (string) $member->user_id)
                ->pluck('id');

            if ($managedLocations->isNotEmpty()) {
                foreach ($managedLocations as $locationId) {
                    $this->assignRoleIfMissing(
                        (string) $member->user_id,
                        (string) $business->id,
                        $locationManagerRole->id,
                        (string) $locationId
                    );
                }
            } else {
                $this->assignRoleIfMissing(
                    (string) $member->user_id,
                    (string) $business->id,
                    $staffRole->id,
                    null
                );
            }
        }
    }

    /**
     * Migrate all businesses.
     */
    public function migrateAllBusinesses(): void
    {
        Business::query()->each(function (Business $business) {
            DB::transaction(fn () => $this->migrateExistingMembers($business));
        });
    }

    /**
     * @param  list<string>|string  $permissions
     * @return list<string>
     */
    private function resolvePermissionKeys(array|string $permissions): array
    {
        if ($permissions === 'all') {
            return config('permissions.keys', []);
        }

        return array_values(array_intersect(
            (array) $permissions,
            config('permissions.keys', [])
        ));
    }

    private function assignRoleIfMissing(
        string $userId,
        string $businessId,
        int $roleId,
        ?string $locationId
    ): void {
        $query = BusinessUserRole::query()
            ->where('user_id', $userId)
            ->where('business_id', $businessId)
            ->where('role_id', $roleId);

        if ($locationId === null) {
            $query->whereNull('location_id');
        } else {
            $query->where('location_id', $locationId);
        }

        if ($query->exists()) {
            return;
        }

        BusinessUserRole::create([
            'user_id' => $userId,
            'business_id' => $businessId,
            'role_id' => $roleId,
            'location_id' => $locationId,
        ]);
    }
}
