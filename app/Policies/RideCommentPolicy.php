<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\User;
use App\Services\GroupPermissionService;
use App\Support\AppPermissions;

class RideCommentPolicy
{
    public function create(User $user, GroupRide $ride): bool
    {
        if (! app(RidePolicy::class)->view($user, $ride)) {
            return false;
        }

        if ($user->isAdmin() || $ride->group_id === null && $user->hasPermission('group_ride.comment')) {
            return true;
        }

        if ($ride->group_id !== null && $ride->group) {
            if ($ride->group->isAdmin($user)) {
                return true;
            }

            if (! app(GroupPermissionService::class)->can($user, AppPermissions::ALLOW_ROUTE_COMMENTS, $ride->group)) {
                return false;
            }

            if (! app(GroupPermissionService::class)->can($user, AppPermissions::GROUP_RIDE_COMMENT, $ride->group)) {
                return false;
            }
        }

        return $ride->isAttendee($user->id);
    }

    public function update(User $user, RideComment $comment): bool
    {
        $ride = $comment->ride;

        if ($ride === null || ! app(RidePolicy::class)->view($user, $ride)) {
            return false;
        }

        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.comment.update')) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }

    public function delete(User $user, RideComment $comment): bool
    {
        $ride = $comment->ride;

        if ($ride === null || ! app(RidePolicy::class)->view($user, $ride)) {
            return false;
        }

        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.comment.delete')) {
            return true;
        }

        return $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }
}
