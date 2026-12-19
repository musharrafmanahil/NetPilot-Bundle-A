<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceStatusHistory extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['checked_at' => 'datetime'];
}
