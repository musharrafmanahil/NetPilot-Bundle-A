<?php

namespace App\Http\Requests;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $device = $this->route('device');

        return $device ? $this->user()->can('update', $device) : $this->user()->can('create', Device::class);
    }

    protected function prepareForValidation(): void
    {
        $ip = $this->input('ip_address');
        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
            $this->merge(['ip_address' => inet_ntop(inet_pton($ip))]);
        }
        $mac = $this->input('mac_address');
        if (is_string($mac) && preg_match('/^(?:[a-f0-9]{12}|[a-f0-9]{2}([:-])[a-f0-9]{2}(?:\1[a-f0-9]{2}){4}|[a-f0-9]{4}(?:\.[a-f0-9]{4}){2})$/iD', $mac)) {
            $hex = strtoupper(str_replace(['-', ':', '.'], '', $mac));
            $this->merge(['mac_address' => implode(':', str_split($hex, 2))]);
        }
    }

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:120', 'not_regex:/[[:cntrl:]]/'];
        $presence = $this->isMethod('patch') ? 'sometimes' : 'present';

        return [
            'name' => [$presence, 'required', 'string', 'max:120', 'regex:/[\pL\pN]/u', 'not_regex:/[[:cntrl:]]/'],
            'device_type_id' => [$presence, 'required', 'integer', 'exists:device_types,id'],
            'ip_address' => ['bail', 'nullable', 'string', 'ip'],
            'mac_address' => ['bail', 'nullable', 'string', 'regex:/^[A-F0-9]{2}(:[A-F0-9]{2}){5}$/D', Rule::unique('devices')->ignore($this->route('device'))],
            'hostname' => ['bail', 'nullable', 'string', 'max:253', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/iD'],
            'manufacturer' => $text, 'model' => $text, 'serial_number' => $text, 'location' => $text,
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
