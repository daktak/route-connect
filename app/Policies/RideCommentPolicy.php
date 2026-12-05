<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\User;
use App\Services\GroupPermissionService;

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

            if (! app(GroupPermissionService::class)->can($user, 'allow_route_comments', $ride->group)) {
                return false;
            }
        }

        return $ride->isAttendee($user->id);
    }

    public function update(User $user, RideComment $comment): bool
    {
        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.comment.update')) {
            return true;
        }

        $ride = $comment->ride;

        return $ride !== null
            && $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }

    public function delete(User $user, RideComment $comment): bool
    {
        if ($comment->user_id === $user->id || $user->isAdmin() || $user->hasPermission('group_ride.comment.delete')) {
            return true;
        }

        $ride = $comment->ride;

        return $ride !== null
            && $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }
}
