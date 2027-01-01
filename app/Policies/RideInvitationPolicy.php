<?php

namespace App\Policies;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Models\User;

class RideInvitationPolicy
{
    public function manage(User $user, GroupRide $ride): bool
    {
        if ($ride->group_id !== null && ! config('groups.enabled', true)) {
            return false;
        }

        if ($user->isAdmin() || $user->hasPermission('group_ride.invite')) {
            return true;
        }

        if ($ride->organizer_id === $user->id) {
            return true;
        }

        return $ride->group_id !== null && $ride->group && $ride->group->isAdmin($user);
    }

    public function create(User $user, GroupRide $ride): bool
    {
        return ! $ride->isCompleted()
            && $ride->visibility === 'invite_only'
            && $this->manage($user, $ride);
    }

    public function accept(User $user, RideInvitation $invitation): bool
    {
        return $this->canRespond($user, $invitation);
    }

    public function decline(User $user, RideInvitation $invitation): bool
    {
        return $this->canRespond($user, $invitation);
    }

    private function canRespond(User $user, RideInvitation $invitation): bool
    {
        if (! $invitation->matchesUser($user) || ! $invitation->isPending()) {
            return false;
        }

        if ($invitation->ride?->isCompleted()) {
            return false;
        }

        if ($invitation->ride?->group_id !== null && ! config('groups.enabled', true)) {
            return false;
        }

        return true;
    }

    public function cancel(User $user, RideInvitation $invitation): bool
    {
        return $invitation->ride && $this->manage($user, $invitation->ride);
    }
}
