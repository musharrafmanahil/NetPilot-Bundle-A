<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Monitoring\Monitor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TopologyController
{
    public function index(Monitor $monitor)
    {
        Gate::authorize('viewAny', Device::class);

        return DB::transaction(function () use ($monitor) {
            $links = DB::table('device_connections')
                ->whereIn('device_a', Device::select('id'))
                ->whereIn('device_b', Device::select('id'))
                ->orderBy('id')->get(['id', 'device_a', 'device_b']);

            return $monitor->overview() + [
                'connections' => $links,
                'can_manage' => Gate::allows('create', Device::class),
            ];
        });
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Device::class);
        abort_if((bool) array_diff(array_keys($request->all()), ['device_a', 'device_b']), 422);
        $data = $request->validate([
            'device_a' => 'required|integer:strict|min:1',
            'device_b' => 'required|integer:strict|min:1|different:device_a',
        ]);
        $ids = array_values($data);
        sort($ids, SORT_NUMERIC);

        try {
            DB::transaction(function () use ($ids) {
                $devices = Device::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                abort_unless($devices->count() === 2, 422);
                foreach ($devices as $device) {
                    Gate::authorize('update', $device);
                }
                DB::table('device_connections')->insert([
                    'device_a' => $ids[0], 'device_b' => $ids[1],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Devices already connected.');
        }

        return response()->noContent();
    }

    public function destroy(string $id)
    {
        Gate::authorize('create', Device::class);
        abort_unless(filter_var($id, FILTER_VALIDATE_INT), 404);
        $deleted = DB::table('device_connections')->where('id', $id)
            ->whereIn('device_a', Device::select('id'))
            ->whereIn('device_b', Device::select('id'))->delete();
        abort_unless($deleted, 404);

        return response()->noContent();
    }
}
