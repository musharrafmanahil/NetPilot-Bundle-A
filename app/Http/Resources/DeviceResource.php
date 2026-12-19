<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'name', 'device_type_id', 'ip_address', 'mac_address', 'hostname', 'manufacturer', 'model', 'serial_number', 'location', 'description', 'created_at', 'updated_at']) + [
            'device_type' => $this->deviceType->name,
        ] + $this->resource->monitoringSummary();
    }
}
