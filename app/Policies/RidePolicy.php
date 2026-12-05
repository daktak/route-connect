<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\User;
use App\Services\GroupPermissionService;

class RidePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(?User $user, GroupRide $ride): bool
    {
        $permissions = app(GroupPermissionService::class);

        if ($ride->route_id !== null && $ride->route && ! $permissions->canViewRoute($user, $ride->route)) {
            return false;
        }

        return $permissions->canViewRide($user, $ride);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, GroupRide $ride): bool
    {
        if ($ride->organizer_id === $user->id || $user->isAdmin()) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }

    public function delete(User $user, GroupRide $ride): bool
    {
        if ($ride->organizer_id === $user->id || $user->isAdmin()) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }

    public function join(User $user, GroupRide $ride): bool
    {
        return $this->view($user, $ride) && app(GroupPermissionService::class)->canJoinRide($user, $ride);
    }

    public function leave(User $user, GroupRide $ride): bool
    {
        return true;
    }

    public function comment(User $user, GroupRide $ride): bool
    {
        return $this->view($user, $ride);
    }
}
