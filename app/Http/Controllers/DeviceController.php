<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeviceRequest;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use App\Models\DeviceType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    public function count()
    {
        Gate::authorize('viewAny', Device::class);

        return response()->json(['total' => Device::count()]);
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Device::class);
        $input = $request->validate([
            'search' => 'sometimes|nullable|string|max:253',
            'location' => 'sometimes|nullable|string|max:120',
            'device_type_id' => 'sometimes|nullable|integer|exists:device_types,id',
            'sort' => 'sometimes|string|in:name,location,ip_address,created_at,updated_at',
            'direction' => 'sometimes|string|in:asc,desc',
            'page' => 'sometimes|integer|min:1|max:1000000',
            'per_page' => 'sometimes|integer|between:1,100',
        ]);
        $query = Device::with(['deviceType', 'monitoring', 'latestCheck']);
        foreach (['device_type_id', 'location'] as $key) {
            if (isset($input[$key])) {
                $query->where($key, $input[$key]);
            }
        }
        if (isset($input['search'])) {
            $pattern = '%'.strtr($input['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($match) use ($pattern) {
                foreach (['name', 'hostname', 'ip_address', 'mac_address', 'manufacturer', 'model', 'serial_number', 'location', 'description'] as $field) {
                    $match->orWhereRaw("$field LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
        $devices = $query->orderBy($input['sort'] ?? 'name', $input['direction'] ?? 'asc')->orderBy('id')->paginate($input['per_page'] ?? 15)->withQueryString();

        return DeviceResource::collection($devices)->additional([
            'types' => DeviceType::orderBy('name')->get(['id', 'name']),
            'locations' => Device::whereNotNull('location')->distinct()->orderBy('location')->pluck('location'),
            'can_manage' => $request->user()->can('create', Device::class),
        ]);
    }

    public function show(Device $device): DeviceResource
    {
        Gate::authorize('view', $device);

        return new DeviceResource($device->load('deviceType'));
    }

    public function store(DeviceRequest $request): DeviceResource
    {
        return $this->save($request, new Device);
    }

    public function update(DeviceRequest $request, Device $device): DeviceResource
    {
        return $this->save($request, $device);
    }

    private function save(DeviceRequest $request, Device $device): DeviceResource
    {
        try {
            DB::transaction(function () use ($device, $request) {
                $device->fill($request->validated())->save();
                if ($device->wasChanged('ip_address')) {
                    $device->monitoring()->where('source', 'local')->delete();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['mac_address' => 'This MAC address is already registered.']);
        }

        return new DeviceResource($device->load('deviceType'));
    }

    public function destroy(Device $device)
    {
        Gate::authorize('delete', $device);
        $device->delete();

        return response()->noContent();
    }
}
