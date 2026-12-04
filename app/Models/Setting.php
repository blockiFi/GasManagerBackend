<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'type', 'default'];

    public function Settings(): HasMany
    {
        return $this->hasMany(Business_Setting::class);
    }
}
