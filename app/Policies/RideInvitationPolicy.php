<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Models\User;

class RideInvitationPolicy
{
    public function create(User $user, GroupRide $ride): bool
    {
        if ($user->isAdmin() || $user->hasPermission('group_ride.invite')) {
            return true;
        }

        if ($ride->organizer_id === $user->id) {
            return true;
        }

        return $ride->group_id !== null && $ride->group && $ride->group->isAdmin($user);
    }

    public function accept(User $user, RideInvitation $invitation): bool
    {
        return $invitation->user_id === $user->id && $invitation->isPending();
    }

    public function decline(User $user, RideInvitation $invitation): bool
    {
        return $invitation->user_id === $user->id && $invitation->isPending();
    }

    public function cancel(User $user, RideInvitation $invitation): bool
    {
        return $invitation->ride && $this->create($user, $invitation->ride);
    }
}
