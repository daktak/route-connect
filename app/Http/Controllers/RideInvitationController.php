<?php

namespace App\Http\Controllers;

use App\Mail\RideInvitationEmail;
use App\Models\GroupRide;
use App\Models\RideAttendee;
use App\Models\RideInvitation;
use App\Models\User;
use App\Notifications\RideInvited;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class RideInvitationController extends Controller
{
    public function store(Request $request, GroupRide $ride)
    {
        $this->authorize('create', [RideInvitation::class, $ride]);

        $request->validate([
            'user_id' => 'nullable|required_without:email|integer|exists:users,id',
            'email' => 'nullable|required_without:user_id|email|max:255',
        ]);

        abort_if($request->filled('user_id') && $request->filled('email'), 422, 'Choose a user or an email.');

        $email = $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null;
        $user = $request->filled('user_id') ? User::find($request->integer('user_id')) : null;

        if ($email && ! $user && User::whereRaw('lower(email) = ?', [$email])->exists()) {
            return back()
                ->withInput()
                ->withErrors(['email' => 'An account already exists for this email. Invite them directly from the user list.']);
        }

        $inviteeEmail = $user?->email ?? $email;

        abort_unless($inviteeEmail, 422, 'An email is required.');
        abort_unless(strcasecmp($inviteeEmail, Auth::user()->email) !== 0, 422, 'Cannot invite yourself.');

        if (! $user) {
            abort_unless(app(EmailNotificationService::class)->mailConfigured(), 422, 'Mail is not configured.');
        }

        $invitation = RideInvitation::where('group_ride_id', $ride->id)
            ->where(function ($query) use ($user, $inviteeEmail) {
                if ($user) {
                    $query->where('user_id', $user->id);
                }

                $query->orWhereRaw('lower(email) = ?', [strtolower($inviteeEmail)]);
            })
            ->first();

        if ($invitation?->isPending()) {
            return back()->with('success', 'Invitation is already pending.');
        }

        $invitation ??= new RideInvitation(['group_ride_id' => $ride->id]);

        $invitation->fill([
            'user_id' => $user?->id,
            'email' => $user ? null : strtolower($inviteeEmail),
            'invited_by' => Auth::id(),
            'token' => RideInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
            'accepted_at' => null,
            'declined_at' => null,
        ])->save();

        if ($user) {
            $user->notify(new RideInvited($ride, $invitation));
        } elseif (app(EmailNotificationService::class)->mailConfigured()) {
            Mail::to($inviteeEmail)->queue(new RideInvitationEmail($invitation));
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

    public function showAccept(Request $request, RideInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('accept', $invitation);

        return view('ride-invitations.accept', compact('invitation'));
    }

    public function accept(Request $request, RideInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('accept', $invitation);

        $invitation->update([
            'user_id' => $invitation->user_id ?? Auth::id(),
            'accepted_at' => now(),
            'declined_at' => null,
        ]);

        $ride = $invitation->ride;

        if ($ride && ! $ride->isCompleted()) {
            RideAttendee::firstOrCreate(
                [
                    'group_ride_id' => $ride->id,
                    'user_id' => Auth::id(),
                    'ride_version' => $ride->version,
                ],
                ['status' => 'confirmed', 'joined_at' => now()]
            );
        }

        return redirect()->route('rides.show', $invitation->group_ride_id)->with('success', 'Invitation accepted.');
    }

    public function decline(Request $request, RideInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('decline', $invitation);

        $invitation->update(['declined_at' => now(), 'accepted_at' => null]);

        return back()->with('success', 'Invitation declined.');
    }

    private function ensureToken(Request $request, RideInvitation $invitation): void
    {
        if ($invitation->user_id === null && $invitation->email !== null) {
            abort_unless(hash_equals((string) $invitation->token, (string) $request->query('token')), 404);
        }
    }
}
