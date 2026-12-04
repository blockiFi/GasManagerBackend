<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessRolePermission extends Model
{
    protected $fillable = [
        'role_id',
        'permission_key',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(BusinessRole::class, 'role_id');
    }
}
