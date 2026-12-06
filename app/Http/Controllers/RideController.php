<?php

namespace App\Http\Controllers;

use App\Events\RideCancelled;
use App\Events\RideChanged;
use App\Events\RideCreated;
use App\Mail\RideInvitationEmail;
use App\Models\Group;
use App\Models\GroupRide;
use App\Models\GroupRideRouteOption;
use App\Models\RideAttendee;
use App\Models\RideInvitation;
use App\Models\Route;
use App\Models\User;
use App\Notifications\RideInvited;
use App\Policies\RidePolicy;
use App\Services\AirQualityService;
use App\Services\EmailNotificationService;
use App\Services\GroupPermissionService;
use App\Services\RecurrenceService;
use App\Services\TimezoneService;
use App\Services\WeatherService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RideController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->get('status', 'upcoming');
        if (! in_array($status, ['upcoming', 'past', 'all'], true)) {
            $status = 'upcoming';
        }

        $query = GroupRide::with([
            'route' => fn ($q) => $q
                ->select('id', 'name', 'distance_km', 'elevation_gain_m', 'difficulty', 'estimated_time_min')
                ->selectRaw('ST_Y(ST_StartPoint(geometry)) as start_lat, ST_X(ST_StartPoint(geometry)) as start_lng'),
            'organizer',
            'attendees.user',
            'group',
        ])->withCount(['attendees', 'routeOptions'])->visibleTo(Auth::user());

        if ($status === 'upcoming') {
            $query->upcoming();
        } elseif ($status === 'past') {
            $query->past();
        } else {
            $query->orderBy('ride_date');
        }

        if ($request->filled('from')) {
            $from = Carbon::parse($request->from, config('app.default_timezone'))->startOfDay()->utc();
            $query->where('ride_date', '>=', $from);
        }
        if ($request->filled('to')) {
            $to = Carbon::parse($request->to, config('app.default_timezone'))->endOfDay()->utc();
            $query->where('ride_date', '<=', $to);
        }

        $rides = $query->paginate(14)->withQueryString();

        $rides->getCollection()->each(function ($ride) {
            $ride->weather = null;
            $ride->airQuality = null;
        });

        $upcoming = $rides->getCollection()
            ->filter(fn ($ride) => $ride->ride_date->isFuture())
            ->values();

        if ($upcoming->isNotEmpty()) {
            $weather = app(WeatherService::class)->forRides($upcoming);
            $upcoming->each(fn ($ride) => $ride->weather = $weather[$ride->id] ?? null);

            $airQuality = app(AirQualityService::class)->forRides($upcoming);
            $upcoming->each(fn ($ride) => $ride->airQuality = $airQuality[$ride->id] ?? null);
        }

        return view('rides.index', [
            'rides' => $rides,
            'status' => $status,
            'from' => $request->get('from'),
            'to' => $request->get('to'),
        ]);
    }

    public function create(Request $request)
    {
        $preselectedRouteId = $request->query('route');

        $routes = Route::visibleTo(Auth::user())
            ->orderBy('name')
            ->get(['id', 'name', 'distance_km', 'elevation_gain_m', 'difficulty', 'gpx_data']);

        $routes->each(function ($route) {
            $coordinates = $route->geometry['coordinates'] ?? [];
            $start = $coordinates[0] ?? null;
            $route->start_lat = $start[1] ?? null;
            $route->start_lng = $start[0] ?? null;
        });

        $selectedRouteIds = array_map('intval', (array) old(
            'route_ids',
            $preselectedRouteId ? [$preselectedRouteId] : []
        ));

        $groups = collect();
        if (config('groups.enabled', true)) {
            $groups = Auth::user()->groups()->get()->filter(
                fn ($group) => app(GroupPermissionService::class)->canCreateRide(Auth::user(), $group)
            )->values();
        }

        $users = User::whereKeyNot(Auth::id())->orderBy('name')->get(['id', 'name', 'email']);

        return view('rides.create', compact('routes', 'selectedRouteIds', 'groups', 'users'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', GroupRide::class);

        $request->validate([
            'route_ids' => 'required|array|min:1',
            'route_ids.*' => 'exists:routes,id',
            'title' => 'nullable|string|max:255',
            'ride_date' => 'required|date|after:now',
            'meeting_point_name' => 'nullable|string|max:255',
            'meeting_point_lat' => 'nullable|numeric|between:-90,90',
            'meeting_point_lng' => 'nullable|numeric|between:-180,180',
            'max_participants' => 'nullable|integer|min:2',
            'description' => 'nullable|string',
            'group_id' => 'nullable|integer|exists:groups,id',
            'visibility' => ['nullable', Rule::in(['open', 'group', 'invite_only'])],
            'invited_user_ids' => 'nullable|array',
            'invited_user_ids.*' => 'integer|exists:users,id',
            'invite_email' => 'nullable|email|max:255',
            'recurrence' => 'nullable|array',
            'recurrence.freq' => 'nullable|in:daily,weekly,fortnightly,monthly',
            'recurrence.until' => 'nullable|date|after:ride_date|before:+3 months',
            'recurrence.count' => 'nullable|integer|min:2|max:52',
            'recurrence.by_weekday' => 'nullable|integer|between:0,6',
            'recurrence.by_week' => 'nullable|integer|between:1,5',
            'meeting_points' => 'nullable|array|max:20',
            'meeting_points.*.id' => 'nullable|integer|exists:ride_meeting_points,id',
            'meeting_points.*.name' => 'nullable|string|max:255',
            'meeting_points.*.meeting_time' => 'required|date_format:H:i',
            'meeting_points.*.lat' => 'required|numeric|between:-90,90',
            'meeting_points.*.lng' => 'required|numeric|between:-180,180',
        ]);

        $routeIds = array_values(array_unique(array_map('intval', $request->route_ids)));

        foreach ($routeIds as $routeId) {
            $route = Route::findOrFail($routeId);
            abort_unless(app(GroupPermissionService::class)->canViewRoute(Auth::user(), $route), 403, 'Route not visible.');
        }

        $groupId = $request->filled('group_id') ? $request->integer('group_id') : null;
        abort_unless(! $groupId || config('groups.enabled', true), 422, 'Groups are disabled.');
        $visibility = $request->input('visibility', 'open');
        if (! in_array($visibility, ['open', 'group', 'invite_only'], true)) {
            $visibility = 'open';
        }

        $group = $groupId ? Group::findOrFail($groupId) : null;
        $groupPermissions = app(GroupPermissionService::class);

        if ($group && config('groups.enabled', true)) {
            abort_unless($group->isMember(Auth::user()) || $group->isAdmin(Auth::user()) || Auth::user()->isAdmin(), 403, 'Not a group member.');
        }

        if ($visibility === 'group') {
            abort_unless($group && config('groups.enabled', true), 422, 'A group is required for group-only rides.');
            abort_unless($group->isMember(Auth::user()) || $group->isAdmin(Auth::user()) || Auth::user()->isAdmin(), 403, 'Not a group member.');
        }

        if ($visibility === 'invite_only' && ! $group) {
            $isMemberOfAnyGroup = Auth::user()->groups()->exists();
            abort_unless($isMemberOfAnyGroup || config('rides.allow_nonmember_invite_only', false) || Auth::user()->isAdmin(), 403, 'Invite-only rides are not allowed.');
        }

        if ($group) {
            abort_unless(app(RidePolicy::class)->createForGroup(Auth::user(), $group, $visibility), 403, 'Ride creation is not allowed in this group.');
        }

        $rideDateTime = $this->rideDateTime($request, $routeIds);

        $this->validateMeetingPointTimes($request, $rideDateTime);

        $recurrenceRule = null;
        if ($request->filled('recurrence.freq')) {
            $recurrenceRule = array_filter([
                'freq' => $request->input('recurrence.freq'),
                'interval' => 1,
                'until' => $request->input('recurrence.until'),
                'count' => $request->input('recurrence.count'),
                'by_weekday' => $request->input('recurrence.by_weekday', $rideDateTime['ride_date']->dayOfWeek),
                'by_week' => $request->input('recurrence.by_week'),
            ], fn ($v) => $v !== null && $v !== '');
        }

        $root = GroupRide::create([
            'route_id' => $routeIds[0],
            'organizer_id' => Auth::id(),
            'title' => $request->title,
            'ride_date' => $rideDateTime['ride_date'],
            'timezone' => $rideDateTime['timezone'],
            'meeting_point_name' => $request->meeting_point_name,
            'meeting_point_lat' => $request->meeting_point_lat,
            'meeting_point_lng' => $request->meeting_point_lng,
            'max_participants' => $request->max_participants,
            'description' => $request->description,
            'status' => 'planned',
            'version' => 1,
            'recurrence_rule' => $recurrenceRule,
            'recurrence_index' => 0,
            'group_id' => $group?->id,
            'visibility' => $visibility,
        ]);

        foreach ($routeIds as $index => $routeId) {
            GroupRideRouteOption::create([
                'group_ride_id' => $root->id,
                'route_id' => $routeId,
                'sort_order' => $index,
            ]);
        }

        RideAttendee::create([
            'group_ride_id' => $root->id,
            'user_id' => Auth::id(),
            'ride_version' => 1,
            'status' => 'confirmed',
        ]);

        $this->syncMeetingPoints($root, $request->input('meeting_points', []));

        $invitedUserIds = array_values(array_unique(array_map('intval', $request->input('invited_user_ids', []))));
        $this->syncRideInvitations($root, $invitedUserIds, Auth::id());

        if ($request->filled('invite_email')) {
            $this->syncRideEmailInvitations($root, [$request->input('invite_email')], Auth::id());
        }

        event(new RideCreated($root, Auth::user()));

        // Generate occurrences
        if ($recurrenceRule) {
            $until = $recurrenceRule['until'] ?? null ? Carbon::parse($recurrenceRule['until']) : null;
            $dates = app(RecurrenceService::class)->occurrences($root->ride_date, $recurrenceRule, $until, $recurrenceRule['count'] ?? null);
            // skip first (root)
            $dates->shift();
            foreach ($dates as $i => $date) {
                $occ = GroupRide::create([
                    'route_id' => $routeIds[0],
                    'organizer_id' => Auth::id(),
                    'title' => $request->title,
                    'ride_date' => $date,
                    'timezone' => $rideDateTime['timezone'],
                    'meeting_point_name' => $request->meeting_point_name,
                    'meeting_point_lat' => $request->meeting_point_lat,
                    'meeting_point_lng' => $request->meeting_point_lng,
                    'max_participants' => $request->max_participants,
                    'description' => $request->description,
                    'status' => 'planned',
                    'version' => 1,
                    'recurrence_series_id' => $root->id,
                    'recurrence_index' => $i + 1,
                    'group_id' => $group?->id,
                    'visibility' => $visibility,
                ]);
                foreach ($routeIds as $index => $routeId) {
                    GroupRideRouteOption::create([
                        'group_ride_id' => $occ->id,
                        'route_id' => $routeId,
                        'sort_order' => $index,
                    ]);
                }
                RideAttendee::create([
                    'group_ride_id' => $occ->id,
                    'user_id' => Auth::id(),
                    'ride_version' => 1,
                    'status' => 'confirmed',
                ]);

                $this->syncMeetingPoints($occ, $request->input('meeting_points', []));

                $this->syncRideInvitations($occ, $invitedUserIds, Auth::id());

                if ($request->filled('invite_email')) {
                    $this->syncRideEmailInvitations($occ, [$request->input('invite_email')], Auth::id());
                }

                event(new RideCreated($occ, Auth::user()));
            }
        }

        return redirect()->route('rides.show', $root)
            ->with('success', 'Group ride created! You are automatically attending.');
    }

    public function show(GroupRide $ride)
    {
        $this->authorize('view', $ride);

        $ride->load([
            'route.features',
            'organizer',
            'group',
            'attendees.user',
            'attendees' => fn ($q) => $q->where('ride_version', $ride->version),
            'routeOptions.route',
            'meetingPoints',
            'attendees.startMeetingPoint',
            'comments.user',
            'comments.replies.user',
        ]);

        $ride->weather = $ride->ride_date->isFuture()
            ? app(WeatherService::class)->forRide($ride)
            : null;

        $ride->airQuality = $ride->ride_date->isFuture()
            ? app(AirQualityService::class)->forRide($ride)
            : null;

        return view('rides.show', [
            'ride' => $ride,
            'multipleRoutes' => $ride->routeOptions->count() > 1,
            'isAttendee' => $ride->isAttendee(auth()->id()),
        ]);
    }

    public function edit(GroupRide $ride)
    {
        $this->authorize('update', $ride);

        $routes = Route::visibleTo(Auth::user())->orderBy('name')->get(['id', 'name', 'distance_km', 'elevation_gain_m', 'difficulty', 'gpx_data']);

        $routes->each(function ($route) {
            $coordinates = $route->geometry['coordinates'] ?? [];
            $start = $coordinates[0] ?? null;
            $route->start_lat = $start[1] ?? null;
            $route->start_lng = $start[0] ?? null;
        });

        $selectedRouteIds = $ride->routeOptions()->pluck('route_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $groups = collect();
        if (config('groups.enabled', true)) {
            $groups = Auth::user()->groups()->get()->filter(
                fn ($group) => app(GroupPermissionService::class)->canCreateRide(Auth::user(), $group)
                    || $group->isAdmin(Auth::user())
                    || Auth::user()->isAdmin()
            )->values();
        }

        $users = User::whereKeyNot(Auth::id())->orderBy('name')->get(['id', 'name', 'email']);
        $invitedUserIds = $ride->invitations()->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();

        return view('rides.edit', compact('ride', 'routes', 'selectedRouteIds', 'groups', 'users', 'invitedUserIds'));
    }

    public function update(Request $request, GroupRide $ride)
    {
        $this->authorize('update', $ride);

        $request->validate([
            'route_ids' => 'required|array|min:1',
            'route_ids.*' => 'exists:routes,id',
            'title' => 'nullable|string|max:255',
            'ride_date' => 'required|date',
            'meeting_point_name' => 'nullable|string|max:255',
            'meeting_point_lat' => 'nullable|numeric|between:-90,90',
            'meeting_point_lng' => 'nullable|numeric|between:-180,180',
            'max_participants' => 'nullable|integer|min:2',
            'description' => 'nullable|string',
            'status' => ['required', Rule::in(['planned', 'confirmed', 'cancelled', 'completed'])],
            'group_id' => 'nullable|integer|exists:groups,id',
            'visibility' => ['nullable', Rule::in(['open', 'group', 'invite_only'])],
            'invited_user_ids' => 'nullable|array',
            'invited_user_ids.*' => 'integer|exists:users,id',
            'invite_email' => 'nullable|email|max:255',
            'meeting_points' => 'nullable|array|max:20',
            'meeting_points.*.id' => 'nullable|integer|exists:ride_meeting_points,id',
            'meeting_points.*.name' => 'nullable|string|max:255',
            'meeting_points.*.meeting_time' => 'required|date_format:H:i',
            'meeting_points.*.lat' => 'required|numeric|between:-90,90',
            'meeting_points.*.lng' => 'required|numeric|between:-180,180',
        ]);

        $routeIds = array_values(array_unique(array_map('intval', $request->route_ids)));

        foreach ($routeIds as $routeId) {
            $route = Route::findOrFail($routeId);
            abort_unless(app(GroupPermissionService::class)->canViewRoute(Auth::user(), $route), 403, 'Route not visible.');
        }

        $groupId = $request->filled('group_id') ? $request->integer('group_id') : null;
        abort_unless(! $groupId || config('groups.enabled', true), 422, 'Groups are disabled.');
        $visibility = $request->input('visibility', 'open');
        if (! in_array($visibility, ['open', 'group', 'invite_only'], true)) {
            $visibility = 'open';
        }

        $group = $groupId ? Group::findOrFail($groupId) : null;

        if ($group && config('groups.enabled', true)) {
            abort_unless($group->isMember(Auth::user()) || $group->isAdmin(Auth::user()) || Auth::user()->isAdmin(), 403, 'Not a group member.');
        }

        if ($visibility === 'group') {
            abort_unless($group && config('groups.enabled', true), 422, 'A group is required for group-only rides.');
            abort_unless($group->isMember(Auth::user()) || $group->isAdmin(Auth::user()) || Auth::user()->isAdmin(), 403, 'Not a group member.');
        }

        if ($visibility === 'invite_only' && ! $group && $ride->visibility !== 'invite_only') {
            $isMemberOfAnyGroup = Auth::user()->groups()->exists();
            abort_unless($isMemberOfAnyGroup || config('rides.allow_nonmember_invite_only', false) || Auth::user()->isAdmin(), 403, 'Invite-only rides are not allowed.');
        }

        if ($group) {
            abort_unless(app(RidePolicy::class)->createForGroup(Auth::user(), $group, $visibility), 403, 'Ride creation is not allowed in this group.');
        }

        $rideDateTime = $this->rideDateTime($request, $routeIds);
        $rideDate = $rideDateTime['ride_date'];

        $this->validateMeetingPointTimes($request, $rideDateTime);

        $originalRideDate = $ride->ride_date->copy();
        $deltaMinutes = $originalRideDate->diffInMinutes($rideDate, false);

        $currentRouteIds = $ride->routeOptions()->pluck('route_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $criticalChanged = $routeIds !== $currentRouteIds
            || $ride->ride_date->ne($rideDate);

        $newVersion = $criticalChanged ? $ride->version + 1 : $ride->version;

        // Capture current attendees before the version-change trigger removes them.
        $removedAttendees = $criticalChanged
            ? $ride->attendees()
                ->where('ride_version', '<', $newVersion)
                ->where('user_id', '!=', $ride->organizer_id)
                ->with('user')
                ->get()
            : collect();

        $rideTimezone = $rideDateTime['timezone'];

        DB::transaction(function () use ($request, $ride, $criticalChanged, $newVersion, $routeIds, $rideDate, $rideTimezone, $group, $visibility) {
            $ride->update([
                'route_id' => $routeIds[0],
                'title' => $request->title,
                'ride_date' => $rideDate,
                'timezone' => $rideTimezone,
                'meeting_point_name' => $request->meeting_point_name,
                'meeting_point_lat' => $request->meeting_point_lat,
                'meeting_point_lng' => $request->meeting_point_lng,
                'max_participants' => $request->max_participants,
                'description' => $request->description,
                'status' => $request->status,
                'version' => $newVersion,
                'group_id' => $group?->id,
                'visibility' => $visibility,
            ]);

            $this->syncMeetingPoints($ride, $request->input('meeting_points', []));

            if ($criticalChanged) {
                // Rebuild the route options for the new version.
                $ride->routeOptions()->delete();

                foreach ($routeIds as $index => $routeId) {
                    GroupRideRouteOption::create([
                        'group_ride_id' => $ride->id,
                        'route_id' => $routeId,
                        'sort_order' => $index,
                    ]);
                }

                // Keep the organizer confirmed on the new version.
                $ride->attendees()->updateOrCreate(
                    ['user_id' => $ride->organizer_id, 'ride_version' => $newVersion],
                    ['status' => 'confirmed']
                );
            }
        });

        $invitedUserIds = array_values(array_unique(array_map('intval', $request->input('invited_user_ids', []))));
        $this->syncRideInvitations($ride->fresh(), $invitedUserIds, Auth::id());

        if ($request->filled('invite_email')) {
            $this->syncRideEmailInvitations($ride->fresh(), [$request->input('invite_email')], Auth::id());
        }

        if ($criticalChanged) {
            event(new RideChanged(
                $ride,
                'The route or date for this ride changed. Please confirm your attendance again.',
                $removedAttendees,
                Auth::user(),
            ));
        }

        if ($request->input('edit_scope') === 'series') {
            $root = $ride->seriesRoot ?: $ride;

            if ($request->input('status') === 'cancelled') {
                GroupRide::where(function ($q) use ($root) {
                    $q->where('id', $root->id)->orWhere('recurrence_series_id', $root->id);
                })->where('ride_date', '>', $originalRideDate)->update(['status' => 'cancelled']);
            } else {
                $targets = GroupRide::where(function ($q) use ($root) {
                    $q->where('id', $root->id)->orWhere('recurrence_series_id', $root->id);
                })->where('ride_date', '>=', $originalRideDate)->get();

                foreach ($targets as $target) {
                    if ($target->id === $ride->id) {
                        continue;
                    }
                    $newDate = $target->ride_date->copy()->addMinutes($deltaMinutes);
                    $target->update([
                        'title' => $request->title,
                        'ride_date' => $newDate,
                        'timezone' => $rideDateTime['timezone'],
                        'meeting_point_name' => $request->meeting_point_name,
                        'meeting_point_lat' => $request->meeting_point_lat,
                        'meeting_point_lng' => $request->meeting_point_lng,
                        'max_participants' => $request->max_participants,
                        'description' => $request->description,
                        'status' => $request->status,
                        'group_id' => $group?->id,
                        'visibility' => $visibility,
                    ]);

                    $this->syncMeetingPoints($target, $request->input('meeting_points', []));
                }
            }
        }

        if ($request->input('status') === 'cancelled') {
            return redirect()->route('rides.index')
                ->with('success', 'Ride cancelled!');
        }

        return redirect()->route('rides.show', $ride)
            ->with('success', 'Ride updated successfully!');
    }

    public function destroy(GroupRide $ride)
    {
        $this->authorize('delete', $ride);

        $ride->loadMissing('route');

        if (request()->input('scope') === 'series') {
            $root = $ride->seriesRoot ?: $ride;
            GroupRide::where(function ($q) use ($root) {
                $q->where('id', $root->id)->orWhere('recurrence_series_id', $root->id);
            })->where('ride_date', '>=', $ride->ride_date)->delete();

            return redirect()->route('rides.index')->with('success', 'Ride series deleted!');
        }

        $attendees = $ride->confirmedAttendees()
            ->where('ride_version', $ride->version)
            ->where('user_id', '!=', $ride->organizer_id)
            ->with('user')
            ->get();

        $message = 'The ride "'.($ride->title ?: $ride->route?->name).'" on '
            .$ride->ride_date->timezone($ride->timezoneName())->format('l, M j, Y').' has been cancelled.';

        event(new RideCancelled($ride, $message, $attendees));

        $ride->delete();

        return redirect()->route('rides.index')
            ->with('success', 'Ride cancelled!');
    }

    private function syncRideEmailInvitations(GroupRide $ride, array $emails, ?int $invitedBy): void
    {
        $emails = collect($emails)
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter()
            ->unique()
            ->reject(fn ($email) => $invitedBy && Auth::user() && strcasecmp($email, Auth::user()->email) === 0);

        foreach ($emails as $email) {
            $user = User::whereRaw('lower(email) = ?', [$email])->first();

            if ($user) {
                $invitation = RideInvitation::firstOrCreate(
                    ['group_ride_id' => $ride->id, 'user_id' => $user->id],
                    ['invited_by' => $invitedBy, 'token' => RideInvitation::generateToken(), 'expires_at' => now()->addDays(14)]
                );

                if ($invitation->wasRecentlyCreated) {
                    $user->notify(new RideInvited($ride, $invitation));
                }

                continue;
            }

            abort_unless(app(EmailNotificationService::class)->mailConfigured(), 422, 'Mail is not configured.');

            $invitation = RideInvitation::where('group_ride_id', $ride->id)
                ->whereNull('user_id')
                ->whereRaw('lower(email) = ?', [$email])
                ->first();

            if ($invitation?->isPending()) {
                continue;
            }

            $invitation ??= new RideInvitation(['group_ride_id' => $ride->id]);

            $invitation->fill([
                'user_id' => null,
                'email' => $email,
                'invited_by' => $invitedBy,
                'token' => RideInvitation::generateToken(),
                'expires_at' => now()->addDays(14),
                'accepted_at' => null,
                'declined_at' => null,
            ])->save();

            Mail::to($email)->queue(new RideInvitationEmail($invitation));
        }
    }

    private function syncRideInvitations(GroupRide $ride, array $invitedUserIds, ?int $invitedBy): void
    {
        $invitedUserIds = array_values(array_diff($invitedUserIds, [$invitedBy]));

        $ride->invitations()->whereNotIn('user_id', $invitedUserIds ?: [0])->delete();

        foreach ($invitedUserIds as $userId) {
            if ($userId === $invitedBy) {
                continue;
            }

            $invitation = RideInvitation::firstOrCreate(
                ['group_ride_id' => $ride->id, 'user_id' => $userId],
                ['invited_by' => $invitedBy, 'token' => RideInvitation::generateToken()]
            );

            if ($invitation->wasRecentlyCreated) {
                User::find($userId)?->notify(new RideInvited($ride, $invitation));
            }
        }
    }

    /**
     * Validate that additional meeting point times fall after the ride start
     * time on the same date.
     *
     * @param  array{timezone: string, ride_date: Carbon}  $rideDateTime
     */
    private function validateMeetingPointTimes(Request $request, array $rideDateTime): void
    {
        $points = $request->input('meeting_points', []);
        if (! is_array($points) || empty($points)) {
            return;
        }

        $startLocal = $rideDateTime['ride_date']->copy()->timezone($rideDateTime['timezone']);

        foreach ($points as $index => $point) {
            $time = $point['meeting_time'] ?? null;
            if (! $time) {
                continue;
            }

            if ($startLocal->copy()->setTimeFromTimeString($time)->lte($startLocal)) {
                throw ValidationException::withMessages([
                    "meeting_points.$index.meeting_time" => 'Additional meeting point times must be after the ride start time.',
                ]);
            }
        }
    }

    /**
     * Persist additional meeting points for a ride.
     *
     * @param  array<string, mixed>  $points
     */
    private function syncMeetingPoints(GroupRide $ride, array $points): void
    {
        $existing = $ride->meetingPoints()->get()->keyBy('id');
        $keptIds = [];

        collect($points)
            ->filter(fn ($point) => isset($point['meeting_time'], $point['lat'], $point['lng']))
            ->sortBy('meeting_time')
            ->values()
            ->each(function ($point, $index) use ($ride, $existing, &$keptIds) {
                $attributes = [
                    'name' => $point['name'] ?? null,
                    'lat' => $point['lat'],
                    'lng' => $point['lng'],
                    'meeting_time' => $point['meeting_time'],
                    'sort_order' => $index,
                ];

                $id = $point['id'] ?? null;

                if ($id && $existing->has((int) $id)) {
                    $id = (int) $id;
                    $existing->get($id)->update($attributes);
                    $keptIds[] = $id;
                } else {
                    $created = $ride->meetingPoints()->create($attributes);
                    $keptIds[] = $created->id;
                }
            });

        $ride->meetingPoints()->whereNotIn('id', $keptIds)->delete();
    }

    /**
     * Interpret the submitted datetime-local value in the ride's location
     * timezone (meeting point, else the primary route's start point) and
     * return the UTC instant plus the resolved timezone.
     *
     * @return array{timezone: string, ride_date: Carbon}
     */
    private function rideDateTime(Request $request, array $routeIds): array
    {
        $lat = $request->filled('meeting_point_lat') ? (float) $request->meeting_point_lat : null;
        $lng = $request->filled('meeting_point_lng') ? (float) $request->meeting_point_lng : null;

        if (! $lat || ! $lng) {
            $route = Route::find($routeIds[0] ?? null);
            $coordinates = $route?->geometry['coordinates'] ?? [];
            $start = $coordinates[0] ?? null;
            $lat = $start[1] ?? null;
            $lng = $start[0] ?? null;
        }

        $tz = ($lat && $lng)
            ? app(TimezoneService::class)->forCoordinates($lat, $lng)
            : null;
        $tz = $tz ?: config('app.default_timezone');

        return [
            'timezone' => $tz,
            'ride_date' => Carbon::parse($request->ride_date, $tz)->utc(),
        ];
    }
}
