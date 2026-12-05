<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GroupInvitationSent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GroupInvitationController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $invitations = GroupInvitation::with(['group', 'role'])
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->whereHas('group.members', function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->whereHas('role', fn ($role) => $role->where('slug', 'admin'));
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return view('group-invitations.index', compact('invitations'));
    }

    public function myInvitations()
    {
        $user = Auth::user();

        $invitations = GroupInvitation::with(['group', 'role'])
            ->where('user_id', $user->id)
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('created_at', 'desc')
            ->get();

        return view('group-invitations.my', compact('invitations'));
    }

    public function store(Request $request, Group $group)
    {
        $this->authorize('create', [GroupInvitation::class, $group]);

        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role' => 'nullable|in:member,admin',
        ]);

        $userId = $request->integer('user_id');
        abort_unless($userId !== Auth::id(), 422, 'Cannot invite yourself.');
        abort_unless(! $group->isMember(User::find($userId)), 422, 'User is already a member.');

        $invitation = GroupInvitation::firstOrNew(
            ['group_id' => $group->id, 'user_id' => $userId],
            [
                'role_id' => Role::where('slug', $request->input('role', 'member'))->value('id'),
                'invited_by' => Auth::id(),
                'token' => GroupInvitation::generateToken(),
                'expires_at' => now()->addDays(14),
            ]
        );

        if ($invitation->exists && $invitation->isPending()) {
            return back()->with('success', 'Invitation is already pending.');
        }

        $invitation->fill([
            'role_id' => Role::where('slug', $request->input('role', 'member'))->value('id'),
            'invited_by' => Auth::id(),
            'token' => GroupInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
            'accepted_at' => null,
            'declined_at' => null,
        ])->save();

        User::find($userId)?->notify(new GroupInvitationSent($invitation));

        return back()->with('success', 'Invitation sent.');
    }

    public function destroy(Group $group, GroupInvitation $invitation)
    {
        abort_unless($invitation->group_id === $group->id, 404);
        $this->authorize('cancel', $invitation);

        $invitation->delete();

        return back()->with('success', 'Invitation cancelled.');
    }

    public function showAccept(GroupInvitation $invitation)
    {
        $this->authorize('accept', $invitation);

        return view('group-invitations.accept', compact('invitation'));
    }

    public function accept(GroupInvitation $invitation)
    {
        $this->authorize('accept', $invitation);

        $invitation->update(['accepted_at' => now(), 'declined_at' => null]);

        GroupMember::firstOrCreate(
            ['group_id' => $invitation->group_id, 'user_id' => $invitation->user_id],
            ['role_id' => $invitation->role_id, 'joined_at' => now()]
        );

        return redirect()->route('groups.show', $invitation->group_id)->with('success', 'Invitation accepted.');
    }

    public function decline(GroupInvitation $invitation)
    {
        $this->authorize('decline', $invitation);

        $invitation->update(['declined_at' => now(), 'accepted_at' => null]);

        return back()->with('success', 'Invitation declined.');
    }
}
