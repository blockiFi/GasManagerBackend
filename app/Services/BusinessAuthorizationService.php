<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\BusinessUserRole;
use App\Models\Location;
use App\Models\Sale;
use App\Models\Supply;
use App\Models\User;

class BusinessAuthorizationService
{
    public function userCanAccessBusiness(User $user, mixed $businessId): bool
    {
        if ($businessId === null || $businessId === '') {
            return false;
        }

        $business = Business::find($businessId);
        if (! $business) {
            return false;
        }

        if ($this->isOwner($user, $business)) {
            return true;
        }

        if ($this->hasBusinessMembership($user, $businessId)) {
            return true;
        }

        return BusinessUserRole::query()
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->exists();
    }

    /**
     * Owner or explicit business membership (not role-only without pivot).
     */
    public function userHasFullBusinessScope(User $user, mixed $businessId): bool
    {
        $business = Business::find($businessId);
        if (! $business) {
            return false;
        }

        if ($this->isOwner($user, $business)) {
            return true;
        }

        if ($this->hasBusinessMembership($user, $businessId)) {
            return true;
        }

        return BusinessUserRole::query()
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->whereNull('location_id')
            ->exists();
    }

    public function userCanAccessLocation(User $user, mixed $businessId, mixed $locationId): bool
    {
        if (! Location::where('id', $locationId)->where('business_id', $businessId)->exists()) {
            return false;
        }

        $business = Business::find($businessId);
        if (! $business) {
            return false;
        }

        if ($this->isOwner($user, $business)) {
            return true;
        }

        if ($this->userHasGlobalRoleScope($user, $businessId)) {
            return true;
        }

        return BusinessUserRole::query()
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->where('location_id', (string) $locationId)
            ->exists();
    }

    public function userCanAccessSupply(User $user, mixed $supplyId): bool
    {
        $supply = Supply::find($supplyId);
        if (! $supply) {
            return false;
        }

        return $this->userCanAccessLocation($user, $supply->business_id, $supply->location_id);
    }

    /**
     * @return list<int|string>|null null = all locations in business; non-null = restricted ids
     */
    public function userAccessibleLocationIds(User $user, mixed $businessId): ?array
    {
        $business = Business::find($businessId);
        if ($business && $this->isOwner($user, $business)) {
            return null;
        }

        if ($this->userHasGlobalRoleScope($user, $businessId)) {
            return null;
        }

        return BusinessUserRole::query()
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->whereNotNull('location_id')
            ->pluck('location_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function userCanAccessSale(User $user, mixed $saleId): bool
    {
        $sale = Sale::find($saleId);
        if (! $sale) {
            return false;
        }

        return $this->userCanAccessLocation($user, $sale->business_id, $sale->location_id);
    }

    protected function isOwner(User $user, Business $business): bool
    {
        return (string) $business->owner_id === (string) $user->id;
    }

    protected function hasBusinessMembership(User $user, mixed $businessId): bool
    {
        return Business_User::where('user_id', $user->id)->where('business_id', $businessId)->exists();
    }

    protected function userHasGlobalRoleScope(User $user, mixed $businessId): bool
    {
        return BusinessUserRole::query()
            ->where('user_id', (string) $user->id)
            ->where('business_id', (string) $businessId)
            ->whereNull('location_id')
            ->exists();
    }
}
