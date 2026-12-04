<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tank extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'location_id',
        'name',
        'capacity',
        'current_level',
        'prev_level',
        'empty_sale',
        'active',
    ];

    public function Business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function Location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function Dispensers(): HasMany
    {
        return $this->hasMany(Dispenser::class);
    }
}
