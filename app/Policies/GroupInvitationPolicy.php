<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\User;

class GroupInvitationPolicy
{
    public function create(User $user, Group $group): bool
    {
        return app(GroupPolicy::class)->manageInvitations($user, $group);
    }

    public function accept(User $user, GroupInvitation $invitation): bool
    {
        return config('groups.enabled', true) && $invitation->user_id === $user->id && $invitation->isPending();
    }

    public function decline(User $user, GroupInvitation $invitation): bool
    {
        return config('groups.enabled', true) && $invitation->user_id === $user->id && $invitation->isPending();
    }

    public function cancel(User $user, GroupInvitation $invitation): bool
    {
        return $invitation->group && app(GroupPolicy::class)->manageInvitations($user, $invitation->group);
    }
}
