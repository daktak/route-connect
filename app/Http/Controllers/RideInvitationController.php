<?php

namespace App\Http\Controllers;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Models\User;
use App\Notifications\RideInvited;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RideInvitationController extends Controller
{
    public function store(Request $request, GroupRide $ride)
    {
        $this->authorize('create', [RideInvitation::class, $ride]);

        $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $userId = $request->integer('user_id');
        abort_unless($userId !== Auth::id(), 422, 'Cannot invite yourself.');

        $invitation = RideInvitation::firstOrCreate(
            ['group_ride_id' => $ride->id, 'user_id' => $userId],
            ['invited_by' => Auth::id(), 'token' => RideInvitation::generateToken()]
        );

        if ($invitation->wasRecentlyCreated) {
            User::find($userId)?->notify(new RideInvited($ride, $invitation));
        }

        return back()->with('success', 'Invitation sent.');
    }

    public function destroy(GroupRide $ride, RideInvitation $invitation)
    {
        abort_unless($invitation->group_ride_id === $ride->id, 404);
        $this->authorize('cancel', $invitation);

        $invitation->delete();

        return back()->with('success', 'Invitation cancelled.');
    }

    public function accept(RideInvitation $invitation)
    {
        $this->authorize('accept', $invitation);

        $invitation->update(['accepted_at' => now(), 'declined_at' => null]);

        return redirect()->route('rides.show', $invitation->group_ride_id)->with('success', 'Invitation accepted.');
    }

    public function decline(RideInvitation $invitation)
    {
        $this->authorize('decline', $invitation);

        $invitation->update(['declined_at' => now(), 'accepted_at' => null]);

        return back()->with('success', 'Invitation declined.');
    }
}
