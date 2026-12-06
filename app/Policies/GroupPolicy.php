<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;
use App\Services\GroupPermissionService;

class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return config('groups.enabled', true);
    }

    public function view(User $user, Group $group): bool
    {
        if (! config('groups.enabled', true)) {
            return false;
        }

        if ($user->isAdmin() || $group->isMember($user)) {
            return true;
        }

        return in_array($group->effectiveJoinPolicy(), ['open', 'request'], true);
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
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.update', $group);
    }

    public function delete(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.delete', $group);
    }

    public function updateSettings(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.settings.update', $group);
    }

    public function updateMatrix(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.matrix.update', $group);
    }

    public function updateDiscord(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.discord.update', $group);
    }

    public function updateLogo(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.logo.update', $group);
    }

    public function updateNotifications(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.notifications.update', $group);
    }

    public function manageMembers(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.members.manage', $group);
    }

    public function manageInvitations(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.invitations.manage', $group);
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
        return config('groups.enabled', true)
            && app(GroupPermissionService::class)->can($user, 'group.roles.manage', $group);
    }

    public function viewAnyMembers(User $user, Group $group): bool
    {
        return $this->viewMembers($user, $group);
    }

    public function leave(User $user, Group $group): bool
    {
        return config('groups.enabled', true) && $group->isMember($user);
    }

    public function join(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && ! $group->isMember($user)
            && $group->effectiveJoinPolicy() === 'open';
    }

    public function requestJoin(User $user, Group $group): bool
    {
        return config('groups.enabled', true)
            && ! $group->isMember($user)
            && $group->effectiveJoinPolicy() === 'request'
            && ! $group->joinRequests()->where('user_id', $user->id)->where('status', 'pending')->exists();
    }

    public function viewJoinRequests(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }

    public function reviewJoinRequest(User $user, Group $group): bool
    {
        return $this->manageMembers($user, $group);
    }
}
