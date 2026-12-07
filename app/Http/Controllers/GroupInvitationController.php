<?php

namespace App\Http\Controllers;

use App\Mail\GroupInvitationEmail;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\Role;
use App\Models\User;
use App\Notifications\GroupInvitationSent;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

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
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhere(fn ($query) => $query
                        ->whereNull('user_id')
                        ->whereRaw('lower(email) = ?', [strtolower($user->email)]));
            })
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
            'user_id' => 'nullable|required_without:email|integer|exists:users,id',
            'email' => 'nullable|required_without:user_id|email|max:255',
            'role' => 'nullable|in:member,admin',
        ]);

        abort_if($request->filled('user_id') && $request->filled('email'), 422, 'Choose a user or an email.');

        $roleId = Role::where('slug', 'member')->value('id');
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

        if ($user) {
            abort_unless(! $group->isMember($user), 422, 'User is already a member.');
        }

        $invitation = GroupInvitation::where('group_id', $group->id)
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

        $invitation ??= new GroupInvitation(['group_id' => $group->id]);

        $invitation->fill([
            'user_id' => $user?->id,
            'email' => $user ? null : strtolower($inviteeEmail),
            'role_id' => $roleId,
            'invited_by' => Auth::id(),
            'token' => GroupInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
            'accepted_at' => null,
            'declined_at' => null,
        ])->save();

        if ($user) {
            $user->notify(new GroupInvitationSent($invitation));
        } elseif (app(EmailNotificationService::class)->mailConfigured()) {
            Mail::to($inviteeEmail)->queue(new GroupInvitationEmail($invitation));
        }

        return back()->with('success', 'Invitation sent.');
    }

    public function destroy(Group $group, GroupInvitation $invitation)
    {
        abort_unless($invitation->group_id === $group->id, 404);
        $this->authorize('cancel', $invitation);

        $invitation->delete();

        return back()->with('success', 'Invitation cancelled.');
    }

    public function showAccept(Request $request, GroupInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('accept', $invitation);

        return view('group-invitations.accept', compact('invitation'));
    }

    public function accept(Request $request, GroupInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('accept', $invitation);

        if ($invitation->user_id === null) {
            $invitation->user_id = Auth::id();
        }

        $invitation->update(['user_id' => $invitation->user_id, 'accepted_at' => now(), 'declined_at' => null]);

        GroupMember::firstOrCreate(
            ['group_id' => $invitation->group_id, 'user_id' => $invitation->user_id],
            ['role_id' => $invitation->role_id, 'joined_at' => now()]
        );

        return redirect()->route('groups.show', $invitation->group_id)->with('success', 'Invitation accepted.');
    }

    public function decline(Request $request, GroupInvitation $invitation)
    {
        $this->ensureToken($request, $invitation);
        $this->authorize('decline', $invitation);

        $invitation->update(['declined_at' => now(), 'accepted_at' => null]);

        return back()->with('success', 'Invitation declined.');
    }

    private function ensureToken(Request $request, GroupInvitation $invitation): void
    {
        if ($invitation->user_id === null && $invitation->email !== null) {
            abort_unless(hash_equals((string) $invitation->token, (string) $request->query('token')), 404);
        }
    }
}
