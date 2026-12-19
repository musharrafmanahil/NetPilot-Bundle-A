<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\DeviceStatusHistory;
use App\Models\MonitoringConfig;
use App\Monitoring\LocalHealth;
use App\Monitoring\Monitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MonitoringController
{
    public function index(Monitor $monitor)
    {
        Gate::authorize('viewAny', Device::class);

        return $monitor->overview() + ['can_manage' => Gate::allows('create', Device::class)];
    }

    public function history(Device $device)
    {
        Gate::authorize('view', $device);

        return ['checks' => $device->checks()->latest('id')->limit(50)->get(), 'changes' => DeviceStatusHistory::where('device_id', $device->id)->latest('id')->limit(50)->get()];
    }

    public function configure(Request $request, Device $device, LocalHealth $local)
    {
        Gate::authorize('update', $device);
        abort_if((bool) array_diff(array_keys($request->all()), ['source', 'interval_minutes']), 422);
        $data = $request->validate(['source' => 'required|string|in:simulated,local,disabled', 'interval_minutes' => 'required|integer|between:1,60']);
        DB::transaction(function () use ($device, $data, $local) {
            $d = Device::lockForUpdate()->findOrFail($device->id);
            if ($data['source'] === 'disabled') {
                $d->monitoring()->delete();

                return;
            }
            abort_if($data['source'] === 'local' && ! $local->allowed($d), 403);
            $data['address'] = $data['source'] === 'local' ? $d->ip_address : '';
            MonitoringConfig::updateOrCreate(['device_id' => $d->id], $data);
        });

        return response()->noContent();
    }

    public function check(Request $request, Device $device, Monitor $monitor)
    {
        Gate::authorize('update', $device);
        abort_if((bool) $request->all(), 422);
        $result = $monitor->run($device->id);

        return response()->json(['result' => $result], match ($result) {
            'recorded' => 200,
            'disabled', 'blocked' => 403,
            default => 409,
        });
    }
}
