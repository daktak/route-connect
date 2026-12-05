<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupJoinRequest;
use App\Models\GroupMember;
use App\Models\Role;
use App\Notifications\GroupJoinRequestApproved;
use App\Notifications\GroupJoinRequestDeclined;
use App\Notifications\GroupJoinRequested;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GroupJoinController extends Controller
{
    public function join(Group $group)
    {
        $this->authorize('join', $group);

        GroupMember::firstOrCreate(
            ['group_id' => $group->id, 'user_id' => Auth::id()],
            ['role_id' => Role::where('slug', 'member')->value('id'), 'joined_at' => now()]
        );

        return redirect()->route('groups.show', $group)->with('success', 'Joined group.');
    }

    public function request(Request $request, Group $group)
    {
        $this->authorize('requestJoin', $group);

        $request->validate(['message' => 'nullable|string|max:2000']);

        $joinRequest = GroupJoinRequest::create([
            'group_id' => $group->id,
            'user_id' => Auth::id(),
            'status' => GroupJoinRequest::STATUS_PENDING,
            'message' => $request->input('message'),
        ]);

        $group->admins()->with('user')->get()->pluck('user')->filter()->unique('id')->each(
            fn ($admin) => $admin->notify(new GroupJoinRequested($group, $joinRequest))
        );

        return redirect()->route('groups.show', $group)->with('success', 'Join request sent.');
    }

    public function index(Group $group)
    {
        $this->authorize('viewJoinRequests', $group);

        $joinRequests = $group->joinRequests()
            ->where('status', GroupJoinRequest::STATUS_PENDING)
            ->with(['user', 'reviewer'])
            ->latest()
            ->get();

        return view('groups.join-requests', compact('group', 'joinRequests'));
    }

    public function approve(Group $group, GroupJoinRequest $joinRequest)
    {
        $this->authorize('reviewJoinRequest', $group);
        abort_unless($joinRequest->group_id === $group->id, 404);
        abort_unless($joinRequest->isPending(), 422, 'Request already reviewed.');

        DB::transaction(function () use ($group, $joinRequest) {
            GroupMember::firstOrCreate(
                ['group_id' => $group->id, 'user_id' => $joinRequest->user_id],
                ['role_id' => Role::where('slug', 'member')->value('id'), 'joined_at' => now()]
            );

            $joinRequest->update([
                'status' => GroupJoinRequest::STATUS_APPROVED,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);
        });

        $joinRequest->user?->notify(new GroupJoinRequestApproved($group, $joinRequest->fresh()));

        return back()->with('success', 'Join request approved.');
    }

    public function decline(Group $group, GroupJoinRequest $joinRequest)
    {
        $this->authorize('reviewJoinRequest', $group);
        abort_unless($joinRequest->group_id === $group->id, 404);
        abort_unless($joinRequest->isPending(), 422, 'Request already reviewed.');

        $joinRequest->update([
            'status' => GroupJoinRequest::STATUS_DECLINED,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        $joinRequest->user?->notify(new GroupJoinRequestDeclined($group, $joinRequest->fresh()));

        return back()->with('success', 'Join request declined.');
    }
}
