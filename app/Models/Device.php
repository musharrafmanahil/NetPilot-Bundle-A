<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'device_type_id', 'ip_address', 'mac_address', 'hostname', 'manufacturer', 'model', 'serial_number', 'location', 'description'])]
class Device extends Model
{
    use SoftDeletes;

    public function monitoring()
    {
        return $this->hasOne(MonitoringConfig::class);
    }

    public function checks()
    {
        return $this->hasMany(MonitoringCheck::class);
    }

    public function latestCheck()
    {
        return $this->hasOne(MonitoringCheck::class)->ofMany(['id' => 'max'], function ($query) {
            $query->whereExists(function ($config) {
                $config->selectRaw('1')->from('monitoring_configs')
                    ->whereColumn('monitoring_configs.device_id', 'monitoring_checks.device_id')
                    ->whereColumn('monitoring_configs.address', 'monitoring_checks.address')
                    ->whereColumn('monitoring_configs.source', 'monitoring_checks.source');
            });
        });
    }

    public function monitoringSummary(): array
    {
        $c = $this->monitoring;
        $last = $this->latestCheck;
        if ($c?->source === 'local' && $c->address !== $this->ip_address) {
            $c = null;
        }
        if (! $c || $last?->source !== $c->source || $last->address !== $c->address) {
            $last = null;
        }
        $status = $last ? ($last->checked_at->lte(now()->subMinutes(2 * $c->interval_minutes)) ? 'stale' : $last->status) : 'unknown';

        return ['monitoring_status' => $status, 'source' => $c?->source, 'interval_minutes' => $c?->interval_minutes, 'checked_at' => $last?->checked_at, 'latency_ms' => $last?->latency_ms];
    }

    public function deviceType(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class);
    }
}
