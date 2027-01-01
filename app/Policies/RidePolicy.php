<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\GroupRide;
use App\Models\User;
use App\Services\GroupPermissionService;
use App\Support\AppPermissions;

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

        if (! $permissions->canViewRide($user, $ride)) {
            return false;
        }

        if ($ride->group_id === null) {
            return true;
        }

        return $permissions->can($user, AppPermissions::GROUP_RIDE_VIEW, $ride->group);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function createForGroup(User $user, Group $group, string $visibility = 'open'): bool
    {
        return app(GroupPermissionService::class)->canCreateRide($user, $group)
            && $group->isMember($user)
            && config('groups.enabled', true);
    }

    public function update(User $user, GroupRide $ride): bool
    {
        if ($ride->isCompleted()) {
            return $user->isAdmin() || $ride->organizer_id === $user->id;
        }

        if ($ride->organizer_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.update')) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, 'group_ride.update', $ride->group);
    }

    public function delete(User $user, GroupRide $ride): bool
    {
        if ($ride->isCompleted()) {
            return $user->isAdmin();
        }

        if ($ride->organizer_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.delete')) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user)
            && app(GroupPermissionService::class)->can($user, 'group_ride.delete', $ride->group);
    }

    public function join(User $user, GroupRide $ride): bool
    {
        if (! $this->view($user, $ride) || ! app(GroupPermissionService::class)->canJoinRide($user, $ride)) {
            return false;
        }

        if ($ride->group_id === null) {
            return true;
        }

        return $user->isAdmin()
            || $ride->group?->isAdmin($user)
            || app(GroupPermissionService::class)->can($user, AppPermissions::GROUP_RIDE_JOIN, $ride->group);
    }

    public function leave(User $user, GroupRide $ride): bool
    {
        return ! $ride->isCompleted();
    }

    public function comment(User $user, GroupRide $ride): bool
    {
        return app(RideCommentPolicy::class)->create($user, $ride);
    }
}
