<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;

class GroupMemberPolicy
{
    public function create(User $user, Group $group): bool
    {
        return app(GroupPolicy::class)->manageMembers($user, $group);
    }

    public function update(User $user, GroupMember $member): bool
    {
        return $member->group && app(GroupPolicy::class)->updateMemberRole($user, $member->group);
    }

    public function delete(User $user, GroupMember $member): bool
    {
        return $member->group && app(GroupPolicy::class)->removeMember($user, $member->group);
    }
}
