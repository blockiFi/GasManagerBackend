<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessUserRole;
use App\Models\User;

class PermissionService
{
    /**
     * @return array{
     *   role: string,
     *   is_owner: bool,
     *   managed_location_ids: list<string>|null,
     *   capabilities: array<string, bool>,
     *   roles: list<array{id: int, assignment_id: int, name: string, location_id: string|null}>
     * }
     */
    public function forUser(User $user, mixed $businessId): array
    {
        $business = Business::find($businessId);
        if (! $business) {
            return $this->emptyPayload();
        }

        $isOwner = (string) $business->owner_id === (string) $user->id;
        if ($isOwner) {
            return $this->ownerPayload();
        }

        $assignments = BusinessUserRole::with('role.permissions')
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->get();

        $granted = [];
        $scopedLocationIds = [];
        $hasGlobalScope = false;
        $roleNames = [];

        foreach ($assignments as $assignment) {
            if (! $assignment->role) {
                continue;
            }

            $roleNames[] = $assignment->role->name;

            foreach ($assignment->role->permissions as $permission) {
                $granted[$permission->permission_key] = true;
            }

            if ($assignment->location_id) {
                $scopedLocationIds[] = (string) $assignment->location_id;
            } else {
                $hasGlobalScope = true;
            }
        }

        $managedLocationIds = $hasGlobalScope
            ? null
            : array_values(array_unique($scopedLocationIds));

        $allKeys = $this->allCapabilityKeys();

        return [
            'role' => count($roleNames) > 0 ? implode(', ', array_unique($roleNames)) : 'none',
            'is_owner' => false,
            'managed_location_ids' => $managedLocationIds,
            'capabilities' => array_merge(array_fill_keys($allKeys, false), $granted),
            'roles' => $assignments->map(fn (BusinessUserRole $a) => [
                'id' => $a->role_id,
                'assignment_id' => $a->id,
                'name' => $a->role?->name,
                'location_id' => $a->location_id,
            ])->values()->all(),
        ];
    }

    public function userHasCapability(User $user, mixed $businessId, string $capabilityKey, ?string $locationId = null): bool
    {
        $payload = $this->forUser($user, $businessId);

        if ($payload['is_owner']) {
            return true;
        }

        if (! ($payload['capabilities'][$capabilityKey] ?? false)) {
            return false;
        }

        if ($locationId === null || ! in_array($capabilityKey, config('permissions.location_scoped', []), true)) {
            return true;
        }

        if ($payload['managed_location_ids'] === null) {
            return true;
        }

        return in_array((string) $locationId, $payload['managed_location_ids'], true);
    }

    /**
     * @return list<string>
     */
    public function allCapabilityKeys(): array
    {
        return config('permissions.keys', []);
    }

    /**
     * @return array{
     *   role: string,
     *   is_owner: bool,
     *   managed_location_ids: null,
     *   capabilities: array<string, bool>,
     *   roles: list<array>
     * }
     */
    private function ownerPayload(): array
    {
        return [
            'role' => 'owner',
            'is_owner' => true,
            'managed_location_ids' => null,
            'capabilities' => array_fill_keys($this->allCapabilityKeys(), true),
            'roles' => [],
        ];
    }

    /**
     * @return array{
     *   role: string,
     *   is_owner: bool,
     *   managed_location_ids: list<string>,
     *   capabilities: array<string, bool>,
     *   roles: list<array>
     * }
     */
    private function emptyPayload(): array
    {
        return [
            'role' => 'none',
            'is_owner' => false,
            'managed_location_ids' => [],
            'capabilities' => array_fill_keys($this->allCapabilityKeys(), false),
            'roles' => [],
        ];
    }
}
