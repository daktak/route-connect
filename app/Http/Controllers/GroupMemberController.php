<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

class GroupMemberController extends Controller
{
    public function index(Group $group)
    {
        $this->authorize('manageMembers', $group);

        $group->load(['members.role', 'members.user', 'invitations.role', 'invitations.user']);

        $members = $group->members;
        $pendingInvitations = $group->invitations->filter(fn ($i) => $i->isPending())->values();
        $memberUserIds = $members->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $pendingUserIds = $pendingInvitations->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $users = User::whereNotIn('id', array_merge($memberUserIds, $pendingUserIds))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('groups.members', compact('group', 'members', 'pendingInvitations', 'users'));
    }

    public function store(Request $request, Group $group)
    {
        $this->authorize('addMember', $group);

        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role' => 'nullable|in:member,admin',
        ]);

        abort_unless($request->integer('user_id') !== auth()->id(), 422, 'Cannot add yourself.');

        $roleId = Role::where('slug', 'member')->value('id');

        if ($group->members()->where('user_id', $request->integer('user_id'))->exists()) {
            return back()->withErrors(['user_id' => 'User is already a member or admin.']);
        }

        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $request->integer('user_id'),
            'role_id' => $roleId,
            'joined_at' => now(),
        ]);

        return back()->with('success', 'Member added.');
    }

    public function update(Request $request, Group $group, GroupMember $member)
    {
        abort_unless($member->group_id === $group->id, 404);
        $this->authorize('updateMemberRole', $group);

        $request->validate(['role' => 'required|in:member,admin']);

        if ($request->input('role') === 'member' && $member->isAdmin() && $this->isLastAdmin($group, $member->id)) {
            return back()->withErrors(['role' => 'Cannot remove last group admin.']);
        }

        $member->update(['role_id' => Role::where('slug', $request->input('role'))->value('id')]);

        return back()->with('success', 'Member role updated.');
    }

    public function destroy(Group $group, GroupMember $member)
    {
        abort_unless($member->group_id === $group->id, 404);
        $this->authorize('removeMember', $group);

        if ($member->isAdmin() && $this->isLastAdmin($group, $member->id)) {
            return back()->withErrors(['member' => 'Cannot remove last group admin.']);
        }

        $member->delete();

        return back()->with('success', 'Member removed.');
    }

    public function leave(Group $group)
    {
        $this->authorize('leave', $group);

        $member = $group->members()->where('user_id', auth()->id())->firstOrFail();

        if ($member->isAdmin() && $this->isLastAdmin($group, $member->id)) {
            return back()->withErrors(['member' => 'Cannot leave as the last group admin.']);
        }

        $member->delete();

        return redirect()->route('groups.index')->with('success', 'Left group.');
    }

    private function isLastAdmin(Group $group, int $memberId): bool
    {
        return $group->admins()->whereKey($memberId)->exists()
            && $group->admins()->count() <= 1;
    }
}
