<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use App\Role;

class DevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, Role::cases(), true);
    }

    public function view(User $user, Device $device): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && in_array($user->role, [Role::Administrator, Role::NetworkAdministrator], true);
    }

    public function update(User $user, Device $device): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Device $device): bool
    {
        return $this->create($user);
    }
}
