<?php

namespace App\Models;

use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $casts = [
        'trial_ends_at' => 'datetime',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function onTrial(): bool
    {
        return $this->status === 'trialing'
            && $this->trial_ends_at !== null
            && Carbon::now()->lt($this->trial_ends_at);
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && $this->current_period_end !== null
            && Carbon::now()->lt($this->current_period_end);
    }

    public function hasAccess(): bool
    {
        return $this->onTrial() || $this->isActive();
    }

    public function trialDaysLeft(): int
    {
        if (! $this->trial_ends_at) {
            return 0;
        }

        return max(0, (int) Carbon::now()->diffInDays($this->trial_ends_at, false));
    }

    public function planMaxLocations(): ?int
    {
        if (! $this->plan_key) {
            return null;
        }

        $plan = Plan::findByKey($this->plan_key);
        if ($plan) {
            return $plan->max_locations;
        }

        $config = config("plans.{$this->plan_key}");

        return $config['max_locations'] ?? null;
    }

    public static function planConfig(?string $planKey): ?array
    {
        if (! $planKey) {
            return null;
        }

        $plan = Plan::findByKey($planKey);
        if ($plan) {
            return $plan->toConfigArray();
        }

        return config("plans.{$planKey}");
    }
}
