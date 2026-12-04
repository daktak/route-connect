<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\RideComment;
use App\Models\User;

class RideCommentPolicy
{
    public function create(User $user, GroupRide $ride): bool
    {
        if ($user->isAdmin()) {
            return app(RidePolicy::class)->view($user, $ride);
        }

        if (! app(RidePolicy::class)->view($user, $ride)) {
            return false;
        }

        if ($ride->group_id !== null && $ride->group && $ride->group->isAdmin($user)) {
            return true;
        }

        return $ride->isAttendee($user->id);
    }

    public function update(User $user, RideComment $comment): bool
    {
        if ($comment->user_id === $user->id || $user->isAdmin()) {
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
        if ($comment->user_id === $user->id || $user->isAdmin()) {
            return true;
        }

        $ride = $comment->ride;

        return $ride !== null
            && $ride->group_id !== null
            && $ride->group
            && $ride->group->isAdmin($user);
    }
}
