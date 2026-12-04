<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispenser extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'meter_reset_at' => 'datetime',
        ];
    }

    public function Business(): BelongsTo 
    {
        return $this->belongsTo(Business::class);

    }
    public function Location(): BelongsTo 
    {
        return $this->belongsTo(Location::class);
    }
    public function Tank(): BelongsTo
    {
        return $this->belongsTo(Tank::class);
    }
    public function Sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
    public function Supplies(): HasMany
    {
        return $this->hasMany(Supply::class);
    }
}
