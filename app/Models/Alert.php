<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Alert extends Model
{
    protected $guarded = ['id'];

    // Called under the monitor's device lock, inside the check transaction.
    public static function evaluate(MonitoringCheck $check): void
    {
        $series = $check->only(['device_id', 'source', 'address']) + ['open' => true];
        $alert = self::where($series)->lockForUpdate()->first();
        if ($check->status === 'online') {
            $alert?->resolve(null);
        } elseif (! $alert) {
            self::create($series + ['severity' => 'warning', 'state' => 'active'])->publish('Check failed');
        } elseif ($alert->severity === 'warning') {
            $alert->update(['severity' => 'critical']);
            $alert->publish('Repeated failure');
        }
    }

    public function resolve(?int $actor): void
    {
        $this->update(['open' => null, 'severity' => 'informational', 'state' => 'resolved', 'resolved_by' => $actor, 'resolved_at' => now()]);
        $this->publish($actor ? 'Manually resolved' : 'Check recovered');
    }

    private function publish(string $event): void
    {
        DB::table('alert_notifications')->insertUsing(
            ['user_id', 'alert_id', 'event', 'severity', 'created_at'],
            DB::table('users')->where('is_active', true)->selectRaw('id, ?, ?, ?, ?', [$this->id, $event, $this->severity, now()])
        );
    }
}
