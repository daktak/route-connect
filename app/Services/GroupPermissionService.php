<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupRide;
use App\Models\Route;
use App\Models\User;
use App\Support\AppPermissions;

class GroupPermissionService
{
    public function isMember(User $user, Group $group): bool
    {
        return $group->isMember($user);
    }

    public function isAdmin(User $user, Group $group): bool
    {
        return $user->isAdmin() || $group->isAdmin($user);
    }

    public function can(?User $user, string $permission, ?Group $group = null): bool
    {
        if ($user === null) {
            return false;
        }

        if ($group !== null && ! config('groups.enabled', true)) {
            return false;
        }

        if ($user->isAdmin() || $user->hasPermission($permission)) {
            return true;
        }

        if (! $group) {
            return false;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        if (! $group->isMember($user)) {
            return false;
        }

        if ($group->hasPermission($permission)) {
            return true;
        }

        return $group->members()
            ->where('user_id', $user->id)
            ->whereHas('role', fn ($role) => $role->whereHas('permissions', fn ($permissions) => $permissions->where('permissions.slug', $permission)))
            ->exists();
    }

    public function canInGroup(User $user, Group $group, string $permission): bool
    {
        return $this->can($user, $permission, $group);
    }

    public function canCreateRide(User $user, ?Group $group): bool
    {
        if (! $group) {
            return $user->isAdmin() || $user->hasPermission(AppPermissions::GROUP_RIDE_CREATE);
        }

        if (! config('groups.enabled', true)) {
            return false;
        }

        return $this->can($user, AppPermissions::ALLOW_GROUP_RIDE_CREATION, $group)
            || $this->can($user, AppPermissions::GROUP_RIDE_CREATE, $group);
    }

    public function canCreateGroupOnlyRide(User $user, Group $group): bool
    {
        return $this->canCreateRide($user, $group) && $group->isMember($user);
    }

    public function canCreateRoute(User $user, ?Group $group): bool
    {
        if (! $group) {
            return true;
        }

        return $this->can($user, AppPermissions::ALLOW_GROUP_ROUTE_CREATION, $group)
            || $this->can($user, AppPermissions::ROUTE_CREATE, $group);
    }

    public function canCreateGroupRoute(User $user, Group $group): bool
    {
        return $this->canCreateRoute($user, $group);
    }

    public function canCreateGroupOnlyRoute(User $user, Group $group): bool
    {
        return $this->canCreateRoute($user, $group) && $group->isMember($user);
    }

    public function canCommentOnRoute(User $user, Route $route): bool
    {
        if (! $this->canViewRoute($user, $route)) {
            return false;
        }

        if ($route->group_id === null) {
            return true;
        }

        return config('groups.enabled', true)
            && $this->can($user, AppPermissions::ALLOW_ROUTE_COMMENTS, $route->group)
            && $this->can($user, AppPermissions::ROUTE_COMMENT, $route->group);
    }

    public function canCreateRouteComment(User $user, Route $route): bool
    {
        return $this->canCommentOnRoute($user, $route);
    }

    public function canRateRoute(User $user, Route $route): bool
    {
        if (! $this->canViewRoute($user, $route)) {
            return false;
        }

        if ($route->group_id === null) {
            return true;
        }

        return config('groups.enabled', true)
            && $this->can($user, AppPermissions::ALLOW_ROUTE_RATINGS, $route->group)
            && $this->can($user, AppPermissions::ROUTE_RATE, $route->group);
    }

    public function canViewRoute(?User $user, Route $route): bool
    {
        if ($route->group_id !== null && ! config('groups.enabled', true)) {
            return false;
        }

        if ($user?->isAdmin()) {
            return true;
        }

        if ($route->group_id !== null) {
            $group = $route->group;

            return config('groups.enabled', true) && $group && $user !== null && $group->isMember($user);
        }

        if ($route->user_id !== null && $route->user_id === $user?->id) {
            return true;
        }

        $visibility = $route->visibility ?: ($route->is_public ? 'public' : 'private');
        if ($visibility === 'public' && $route->is_public) {
            return true;
        }

        if ($visibility === 'group') {
            $group = $route->group;

            return $group && $user !== null && $group->isMember($user);
        }

        return false;
    }

    public function canViewRide(?User $user, GroupRide $ride): bool
    {
        if ($ride->group_id !== null && ! config('groups.enabled', true)) {
            return false;
        }

        if ($user?->isAdmin()) {
            return true;
        }

        if ($ride->group_id !== null) {
            $group = $ride->group;

            if (! config('groups.enabled', true) || ! $group || $user === null || ! $group->isMember($user)) {
                return false;
            }

            if ($ride->isInviteOnly()) {
                return $ride->organizer_id === $user->id
                    || $ride->isInvited($user->id)
                    || $group->isAdmin($user);
            }

            return true;
        }

        if ($ride->organizer_id !== null && $ride->organizer_id === $user?->id) {
            return true;
        }

        if ($ride->isOpen() && $ride->group_id === null) {
            return true;
        }

        if ($ride->isGroupOnly()) {
            $group = $ride->group;

            return $group && $user !== null && $group->isMember($user);
        }

        if ($ride->isInviteOnly()) {
            return $user !== null && $ride->isInvited($user->id);
        }

        return false;
    }

    public function canJoinRide(User $user, GroupRide $ride): bool
    {
        if (! $this->canViewRide($user, $ride)) {
            return false;
        }

        if (in_array($ride->status, ['cancelled', 'completed'], true)) {
            return false;
        }

        if ($ride->max_participants && $ride->attendees_count >= $ride->max_participants) {
            return false;
        }

        if ($ride->isGroupOnly()) {
            $group = $ride->group;

            return $group && $group->isMember($user);
        }

        if ($ride->isInviteOnly()) {
            return $ride->organizer_id === $user->id || $ride->isInvited($user->id) || $user->isAdmin() || ($ride->group && $ride->group->isAdmin($user));
        }

        return true;
    }
}
