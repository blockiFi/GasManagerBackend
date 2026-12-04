<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Support\Str;

class SubscriptionService
{
    public function ensureForBusiness(Business $business): Subscription
    {
        $subscription = Subscription::query()
            ->where('business_id', (string) $business->id)
            ->first();

        if ($subscription) {
            return $subscription;
        }

        $subscription = new Subscription;
        $subscription->business_id = (string) $business->id;
        $subscription->status = 'trialing';
        $subscription->trial_ends_at = Carbon::now()->addDays(14);
        $subscription->save();

        return $subscription;
    }

    public function createTrialForNewBusiness(Business $business): Subscription
    {
        return $this->ensureForBusiness($business);
    }

    public function generateReference(string $businessId, string $planKey): string
    {
        return 'gm_sub_'.Str::lower(Str::random(8)).'_'.$businessId.'_'.$planKey.'_'.time();
    }

    public function availablePlans(): array
    {
        $plans = Plan::allActiveKeyed();
        if ($plans === []) {
            $plans = config('plans', []);
        }

        return collect($plans)
            ->map(fn (array $plan, string $key) => array_merge(['key' => $key], $plan))
            ->values()
            ->all();
    }

    /**
     * Returns max manageable locations when locking applies, or null when no lock.
     */
    public function maxLocationsForAccess(Subscription $subscription): ?int
    {
        if (! $subscription->isActive()) {
            return null;
        }

        $max = $subscription->planMaxLocations();

        return $max === null ? null : (int) $max;
    }

    /**
     * @return list<int|string>
     */
    public function allowedLocationIds(Business $business): array
    {
        $subscription = $this->ensureForBusiness($business);
        $max = $this->maxLocationsForAccess($subscription);

        $ids = Location::query()
            ->where('business_id', '=', (string) $business->id)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        if ($max === null) {
            return $ids;
        }

        return array_slice($ids, 0, $max);
    }

    /**
     * @return list<int|string>
     */
    public function lockedLocationIds(Business $business): array
    {
        $subscription = $this->ensureForBusiness($business);
        $max = $this->maxLocationsForAccess($subscription);

        if ($max === null) {
            return [];
        }

        $ids = Location::query()
            ->where('business_id', '=', (string) $business->id)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        return array_slice($ids, $max);
    }

    public function isLocationLocked(Business $business, int|string $locationId): bool
    {
        $allowed = $this->allowedLocationIds($business);

        return ! in_array((string) $locationId, $allowed, true);
    }
}
