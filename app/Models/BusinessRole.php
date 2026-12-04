<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessRole extends Model
{
    protected $fillable = [
        'business_id',
        'name',
        'description',
        'is_system',
    ];

    protected $casts = [
        'is_system' => 'boolean',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(BusinessRolePermission::class, 'role_id');
    }

    public function userAssignments(): HasMany
    {
        return $this->hasMany(BusinessUserRole::class, 'role_id');
    }
}
