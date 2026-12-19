<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeviceType extends Model
{
    public $timestamps = false;

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
