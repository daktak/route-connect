<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupRide;
use App\Models\Route;
use App\Models\User;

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

    public function canInGroup(User $user, Group $group, string $permission): bool
    {
        if (! config('groups.enabled', true)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        if (! $group->isMember($user)) {
            return false;
        }

        return $group->hasPermission($permission);
    }

    public function canCreateRide(User $user, ?Group $group): bool
    {
        if (! config('groups.enabled', true)) {
            return true;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if (! $group) {
            return true;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        return $group->isMember($user) && $group->hasPermission('allow_group_ride_creation');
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

        if (! config('groups.enabled', true)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        return $group->isMember($user) && $group->hasPermission('allow_group_route_creation');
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
        if ($user->isAdmin()) {
            return true;
        }

        if (! $this->canViewRoute($user, $route)) {
            return false;
        }

        $group = $route->group;
        if (! $group) {
            return true;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        return $group->isMember($user) && $group->hasPermission('allow_route_comments');
    }

    public function canCreateRouteComment(User $user, Route $route): bool
    {
        return $this->canCommentOnRoute($user, $route);
    }

    public function canRateRoute(User $user, Route $route): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $this->canViewRoute($user, $route)) {
            return false;
        }

        $group = $route->group;
        if (! $group) {
            return true;
        }

        if ($group->isAdmin($user)) {
            return true;
        }

        return $group->isMember($user) && $group->hasPermission('allow_route_ratings');
    }

    public function canViewRoute(?User $user, Route $route): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }

        if ($route->group_id !== null) {
            $group = $route->group;

            return $group && $user !== null && $group->isMember($user);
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
        if ($user?->isAdmin()) {
            return true;
        }

        if ($ride->group_id !== null) {
            $group = $ride->group;

            if (! $group || $user === null || ! $group->isMember($user)) {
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

        if (in_array($ride->status, ['cancelled'], true)) {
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
            return $ride->organizer_id === $user->id || $ride->isInvited($user->id) || $user->isAdmin();
        }

        return true;
    }
}
