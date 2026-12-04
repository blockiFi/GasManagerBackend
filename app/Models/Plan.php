<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'key',
        'name',
        'price_kobo',
        'amount_ngn',
        'max_locations',
        'description',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'max_locations' => 'integer',
        ];
    }

    public function toConfigArray(): array
    {
        return [
            'name' => $this->name,
            'amount_kobo' => $this->price_kobo,
            'amount_ngn' => $this->amount_ngn,
            'max_locations' => $this->max_locations,
            'description' => $this->description,
        ];
    }

    public static function findByKey(?string $key): ?self
    {
        if (! $key) {
            return null;
        }

        return static::query()->where('key', $key)->where('is_active', true)->first();
    }

    public static function allActiveKeyed(): array
    {
        $plans = static::query()->where('is_active', true)->orderBy('sort')->get();
        if ($plans->isEmpty()) {
            return config('plans', []);
        }

        return $plans->mapWithKeys(fn (self $plan) => [$plan->key => $plan->toConfigArray()])->all();
    }
}
