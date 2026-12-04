<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiActionSetting extends Model
{
    protected $fillable = ['action', 'provider', 'model', 'updated_by'];
}
