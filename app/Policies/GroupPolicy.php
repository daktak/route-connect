<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;

class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return config('groups.enabled', true);
    }

    public function view(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && ($user->isAdmin() || $group->isMember($user));
    }

    public function viewMembers(User $user, Group $group): bool
    {
        return $this->view($user, $group);
    }

    public function create(User $user): bool
    {
        if (! config('groups.enabled', true)) {
            return false;
        }

        if (config('groups.anyone_can_create', true)) {
            return true;
        }

        return $user->isAdmin();
    }

    public function update(User $user, Group $group): bool
    {
        return config('groups.enabled', true) && ($user->isAdmin() || $group->isAdmin($user));
    }

    public function delete(User $user, Group $group): bool
    {
        return config('groups.enabled', true) && ($user->isAdmin() || $group->isAdmin($user));
    }

    public function manageMembers(User $user, Group $group): bool
    {
        return config('groups.enabled', true) && ($user->isAdmin() || $group->isAdmin($user));
    }

    public function manageInvitations(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }

    public function addMember(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }

    public function removeMember(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }

    public function updateMemberRole(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }

    public function viewAnyMembers(User $user, Group $group): bool
    {
        return $this->viewMembers($user, $group);
    }

    public function leave(User $user, Group $group): bool
    {
        return config('groups.enabled', true) && $group->isMember($user);
    }
}
