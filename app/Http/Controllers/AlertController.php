<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AlertController
{
    public function index(Request $request): array
    {
        Gate::authorize('viewAny', Device::class);
        $rules = [
            'page' => 'integer|between:1,1000000',
            'search' => 'nullable|string|max:100',
            'source' => 'string|in:simulated,local',
            'severity' => 'string|in:informational,warning,critical',
            'state' => 'string|in:active,acknowledged,resolved',
        ];
        abort_if((bool) array_diff_key($request->all(), $rules), 422);
        $data = $request->validate($rules);
        $query = Alert::join('devices', 'devices.id', '=', 'alerts.device_id')
            ->select('alerts.*', 'devices.name', 'devices.deleted_at as archived_at');
        if (Gate::allows('manage-incidents')) {
            $query->leftJoin('incidents', 'incidents.alert_id', '=', 'alerts.id')->addSelect('incidents.id as incident_id');
        }
        foreach (['source', 'severity', 'state'] as $field) {
            if (isset($data[$field])) {
                $query->where("alerts.$field", $data[$field]);
            }
        }
        if (isset($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->where(fn ($q) => $q->whereLike('devices.name', $term)->orWhereLike('alerts.address', $term));
        }

        return [
            'alerts' => $query->latest('alerts.updated_at')->orderByDesc('alerts.id')->paginate(10),
            'active' => Alert::where('state', 'active')->count(),
            'simulated_active' => Alert::where('state', 'active')->where('source', 'simulated')->count(),
            'can_manage' => Gate::allows('manage-alerts'),
        ];
    }

    public function update(Request $request, int $id)
    {
        Gate::authorize('manage-alerts');
        abort_if((bool) array_diff(array_keys($request->all()), ['state']), 422);
        $state = $request->validate(['state' => 'required|string|in:acknowledged,resolved'])['state'];
        DB::transaction(function () use ($request, $id, $state) {
            $alert = Alert::lockForUpdate()->findOrFail($id);
            abort_if(! $alert->open || $alert->state === $state, 409);
            if ($state === 'resolved') {
                $alert->resolve($request->user()->id);
            } else {
                $alert->update(['state' => $state, 'acknowledged_by' => $request->user()->id, 'acknowledged_at' => now()]);
            }
        });

        return response()->noContent();
    }

    public function unread(Request $request): array
    {
        Gate::authorize('viewAny', Device::class);
        abort_if((bool) $request->all(), 422);

        return ['unread' => DB::table('alert_notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->count()];
    }

    public function notifications(Request $request): array
    {
        Gate::authorize('viewAny', Device::class);
        abort_if((bool) array_diff(array_keys($request->all()), ['page']), 422);
        $request->validate(['page' => 'integer|between:1,1000000']);
        $mine = DB::table('alert_notifications as n')->where('n.user_id', $request->user()->id);

        return [
            'unread' => (clone $mine)->whereNull('read_at')->count(),
            'notifications' => $mine->join('alerts as a', 'a.id', '=', 'n.alert_id')
                ->join('devices as d', 'd.id', '=', 'a.device_id')
                ->select('n.*', 'a.source', 'a.address', 'd.name')
                ->orderByDesc('n.id')->paginate(10),
        ];
    }

    public function read(Request $request, ?int $id = null)
    {
        Gate::authorize('viewAny', Device::class);
        abort_if((bool) $request->all(), 422);
        $mine = DB::table('alert_notifications')->where('user_id', $request->user()->id);
        if ($id !== null) {
            abort_unless($mine->where('id', $id)->exists(), 404);
        }
        $mine->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }
}
