<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupNotificationSetting;
use App\Models\GroupPermission;
use App\Models\GroupRide;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Route;
use App\Models\User;
use App\Services\GroupLogoService;
use App\Support\GroupNotificationEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Group::class);

        $user = Auth::user();
        $groups = Group::with(['members.role', 'routes', 'rides'])->orderBy('name')->get();
        $memberGroupIds = $user->groups()->pluck('groups.id');
        $adminGroupIds = $user->groups()
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id)->whereHas('role', fn ($r) => $r->where('slug', 'admin')))
            ->pluck('groups.id');

        return view('groups.index', [
            'groups' => $groups,
            'memberGroupIds' => $memberGroupIds,
            'adminGroupIds' => $adminGroupIds,
            'canCreate' => $user->can('create', Group::class),
        ]);
    }

    public function create()
    {
        $this->authorize('create', Group::class);

        return view('groups.create', [
            'users' => User::orderBy('name')->get(['id', 'name', 'email']),
            'canAssignFirstAdmin' => Auth::user()->isAdmin() && ! config('groups.anyone_can_create', true),
            'matrixConfigured' => $this->matrixConfigured(),
            'discordConfigured' => $this->discordConfigured(),
            'systemNotificationsConfigured' => $this->systemNotificationsConfigured(),
            'notificationEvents' => GroupNotificationEvents::labels(),
            'openRidesEvent' => GroupNotificationEvents::OPEN_RIDES,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Group::class);

        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:groups,slug',
            'description' => 'nullable|string',
            'external_url' => ['nullable', 'string', 'max:2048', function ($attribute, $value, $fail) {
                if (! $value) {
                    return;
                }

                $parts = parse_url($value);
                $scheme = strtolower($parts['scheme'] ?? '');
                $host = strtolower($parts['host'] ?? '');

                if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                    $fail('The group link must be a valid HTTP or HTTPS URL.');
                }
            }],
            'join_policy' => 'nullable|in:open,request,invite',
            'show_group_name_to_nonmembers' => 'nullable|boolean',
            'include_in_system_notifications' => 'nullable|boolean',
            'matrix_room_id' => 'nullable|string|max:255',
            'matrix_notifications_mode' => 'nullable|in:group,group_and_open',
            'discord_webhook_url' => ['nullable', 'url', 'max:2048', function ($attribute, $value, $fail) {
                if (! $value) {
                    return;
                }

                $parts = parse_url($value);
                $host = strtolower($parts['host'] ?? '');
                $scheme = strtolower($parts['scheme'] ?? '');

                if ($scheme !== 'https' || ! in_array($host, ['discord.com', 'www.discord.com', 'discordapp.com', 'www.discordapp.com'], true)) {
                    $fail('The Discord webhook URL must be an HTTPS Discord webhook.');
                }
            }],
            'discord_notifications_mode' => 'nullable|in:group,group_and_open',
            'allow_route_comments' => 'nullable|boolean',
            'allow_ride_comments' => 'nullable|boolean',
            'allow_route_ratings' => 'nullable|boolean',
            'allow_group_ride_creation' => 'nullable|boolean',
            'allow_group_route_creation' => 'nullable|boolean',
            'notification_settings' => 'nullable|array',
            'notification_settings.*' => 'boolean',
            'notification_settings_submitted' => 'nullable|boolean',
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'first_group_admin_user_id' => 'nullable|integer|exists:users,id',
        ]);

        $slug = $request->filled('slug')
            ? Str::slug($request->input('slug'))
            : Str::slug($request->input('name'));

        $slug = $this->uniqueSlug($slug);

        if (! config('groups.anyone_can_create', true) && Auth::user()->isAdmin()) {
            $request->validate(['first_group_admin_user_id' => 'required|integer|exists:users,id']);
        }

        $group = Group::create([
            'name' => $request->input('name'),
            'slug' => $slug,
            'description' => $request->input('description'),
            'created_by' => Auth::id(),
            'external_url' => $request->input('external_url') ?: null,
            'join_policy' => $request->input('join_policy', 'invite'),
            'show_group_name_to_nonmembers' => $request->boolean('show_group_name_to_nonmembers'),
            'include_in_system_notifications' => $this->systemNotificationsConfigured() && $request->boolean('include_in_system_notifications'),
            'matrix_room_id' => $this->matrixConfigured() ? $request->input('matrix_room_id') : null,
            'matrix_notifications_mode' => $this->matrixConfigured() ? $request->input('matrix_notifications_mode', 'group') : 'group',
            'discord_webhook_url' => $this->discordConfigured() ? $request->input('discord_webhook_url') : null,
            'discord_notifications_mode' => $this->discordConfigured() ? $request->input('discord_notifications_mode', 'group') : 'group',
        ]);

        $adminRoleId = Role::where('slug', 'admin')->value('id');
        $memberRoleId = Role::where('slug', 'member')->value('id');

        $adminUserId = $request->filled('first_group_admin_user_id')
            ? $request->integer('first_group_admin_user_id')
            : Auth::id();

        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $adminUserId,
            'role_id' => $adminRoleId,
            'joined_at' => now(),
        ]);

        if ($adminUserId !== Auth::id()) {
            GroupMember::firstOrCreate(
                ['group_id' => $group->id, 'user_id' => Auth::id()],
                ['role_id' => $memberRoleId, 'joined_at' => now()]
            );
        }

        $this->seedDefaultPermissions($group->id);

        foreach (['allow_route_comments', 'allow_ride_comments', 'allow_route_ratings', 'allow_group_ride_creation', 'allow_group_route_creation'] as $permission) {
            $this->setPermission($group->id, $permission, $request->boolean($permission));
        }

        $this->syncNotificationSettings($group, $request);

        if ($request->hasFile('logo')) {
            app(GroupLogoService::class)->update($group, $request->file('logo'));
        }

        return redirect()->route('groups.show', $group)->with('success', 'Group created.');
    }

    public function show(Group $group)
    {
        $this->authorize('view', $group);

        $user = Auth::user();
        $group->load(['members.role', 'members.user', 'invitations.role', 'invitations.user', 'permissions', 'notificationSettings', 'routes', 'rides']);

        $isMember = $group->isMember($user);
        $isAdmin = $group->isAdmin($user) || $user->isAdmin();
        $effectiveJoinPolicy = $group->effectiveJoinPolicy();
        $pendingJoinRequests = $isAdmin
            ? $group->joinRequests()->where('status', 'pending')->count()
            : 0;

        $routes = Route::visibleTo($user)
            ->where('routes.group_id', $group->id)
            ->orderBy('name')
            ->get();

        $rides = GroupRide::visibleTo($user)
            ->where('group_rides.group_id', $group->id)
            ->where('group_rides.ride_date', '>', now())
            ->orderBy('group_rides.ride_date')
            ->get();

        $matrixConfigured = $this->matrixConfigured();
        $discordConfigured = $this->discordConfigured();
        $matrixNotificationsAvailable = $this->matrixNotificationsAvailable($group);
        $discordNotificationsAvailable = $this->discordNotificationsAvailable($group);
        $systemNotificationsConfigured = $this->systemNotificationsConfigured();

        return view('groups.show', compact('group', 'isMember', 'isAdmin', 'effectiveJoinPolicy', 'pendingJoinRequests', 'routes', 'rides', 'matrixConfigured', 'discordConfigured', 'matrixNotificationsAvailable', 'discordNotificationsAvailable', 'systemNotificationsConfigured'));
    }

    public function edit(Group $group)
    {
        $this->authorize('update', $group);

        $group->load(['permissions', 'notificationSettings']);

        $matrixConfigured = $this->matrixConfigured();
        $discordConfigured = $this->discordConfigured();
        $matrixNotificationsAvailable = $this->matrixNotificationsAvailable($group);
        $discordNotificationsAvailable = $this->discordNotificationsAvailable($group);
        $systemNotificationsConfigured = $this->systemNotificationsConfigured();
        $notificationEvents = GroupNotificationEvents::labels();

        return view('groups.edit', compact('group', 'matrixConfigured', 'discordConfigured', 'matrixNotificationsAvailable', 'discordNotificationsAvailable', 'systemNotificationsConfigured', 'notificationEvents'));
    }

    public function update(Request $request, Group $group)
    {
        $this->authorize('update', $group);
        $this->authorize('updateSettings', $group);
        $this->authorize('updateMatrix', $group);
        $this->authorize('updateDiscord', $group);
        $this->authorize('updateNotifications', $group);

        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:groups,slug,'.$group->id,
            'description' => 'nullable|string',
            'matrix_room_id' => 'nullable|string|max:255',
            'matrix_notifications_mode' => [$this->matrixConfigured() && $request->filled('matrix_room_id') ? 'required' : 'nullable', 'in:group,group_and_open'],
            'discord_webhook_url' => ['nullable', 'url', 'max:2048', function ($attribute, $value, $fail) {
                if (! $value) {
                    return;
                }

                $parts = parse_url($value);
                $host = strtolower($parts['host'] ?? '');
                $scheme = strtolower($parts['scheme'] ?? '');

                if ($scheme !== 'https' || ! in_array($host, ['discord.com', 'www.discord.com', 'discordapp.com', 'www.discordapp.com'], true)) {
                    $fail('The Discord webhook URL must be an HTTPS Discord webhook.');
                }
            }],
            'discord_notifications_mode' => [$this->discordConfigured() && $request->filled('discord_webhook_url') ? 'required' : 'nullable', 'in:group,group_and_open'],
            'notification_settings' => 'nullable|array',
            'notification_settings.*' => 'boolean',
            'notification_settings_submitted' => 'nullable|boolean',
            'include_in_system_notifications' => 'nullable|boolean',
            'allow_route_comments' => 'nullable|boolean',
            'allow_ride_comments' => 'nullable|boolean',
            'allow_route_ratings' => 'nullable|boolean',
            'allow_group_ride_creation' => 'nullable|boolean',
            'allow_group_route_creation' => 'nullable|boolean',
            'show_group_name_to_nonmembers' => 'nullable|boolean',
            'join_policy' => 'nullable|in:open,request,invite',
            'external_url' => ['nullable', 'string', 'max:2048', function ($attribute, $value, $fail) {
                if (! $value) {
                    return;
                }

                $parts = parse_url($value);
                $scheme = strtolower($parts['scheme'] ?? '');
                $host = strtolower($parts['host'] ?? '');

                if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                    $fail('The group link must be a valid HTTP or HTTPS URL.');
                }
            }],
        ]);

        $matrixRoomId = $this->matrixConfigured() ? $request->input('matrix_room_id') : $group->matrix_room_id;
        $discordWebhookUrl = $this->discordConfigured() ? $request->input('discord_webhook_url') : $group->discord_webhook_url;

        $group->update([
            'name' => $request->input('name'),
            'slug' => Str::slug($request->input('slug')),
            'description' => $request->input('description'),
            'matrix_room_id' => $matrixRoomId,
            'matrix_notifications_mode' => filled($matrixRoomId) ? $request->input('matrix_notifications_mode', 'group') : $group->matrix_notifications_mode,
            'discord_webhook_url' => $discordWebhookUrl,
            'discord_notifications_mode' => filled($discordWebhookUrl) ? $request->input('discord_notifications_mode', 'group') : $group->discord_notifications_mode,
            'show_group_name_to_nonmembers' => $request->boolean('show_group_name_to_nonmembers'),
            'join_policy' => $request->input('join_policy', $group->join_policy ?: 'invite'),
            'external_url' => $request->input('external_url') ?: null,
            'include_in_system_notifications' => $this->systemNotificationsConfigured()
                ? $request->boolean('include_in_system_notifications')
                : $group->include_in_system_notifications,
        ]);

        $this->setPermission($group->id, 'allow_route_comments', $request->boolean('allow_route_comments'));
        $this->setPermission($group->id, 'allow_ride_comments', $request->boolean('allow_ride_comments'));
        $this->setPermission($group->id, 'allow_route_ratings', $request->boolean('allow_route_ratings'));
        $this->setPermission($group->id, 'allow_ride_comments', $request->boolean('allow_ride_comments'));
        $this->setPermission($group->id, 'allow_group_ride_creation', $request->boolean('allow_group_ride_creation'));
        $this->setPermission($group->id, 'allow_group_route_creation', $request->boolean('allow_group_route_creation'));

        $this->syncNotificationSettings($group, $request);

        return redirect()->route('groups.show', $group)->with('success', 'Group updated.');
    }

    public function destroy(Request $request, Group $group)
    {
        $this->authorize('delete', $group);

        $strategy = $request->input('deletion_strategy');
        $confirmed = $request->boolean('confirmed');

        abort_unless($confirmed && in_array($strategy, ['release_content', 'delete_with_group'], true), 422, 'Confirm group deletion and choose what happens to group routes.');

        if ($strategy === 'release_content') {
            Route::where('group_id', $group->id)->update([
                'visibility' => 'public',
                'is_public' => true,
                'group_id' => null,
            ]);
        } elseif ($strategy === 'delete_with_group') {
            Route::where('group_id', $group->id)->delete();
            GroupRide::where('group_id', $group->id)->delete();
        }

        if ($group->logo_path) {
            Storage::disk('public')->delete($group->logo_path);
        }

        $group->delete();

        return redirect()->route('groups.index')->with('success', 'Group deleted.');
    }

    private function discordConfigured(): bool
    {
        return config('groups.discord_notifications', false);
    }

    private function matrixNotificationsAvailable(Group $group): bool
    {
        return $this->matrixConfigured() && filled($group->matrix_room_id);
    }

    private function discordNotificationsAvailable(Group $group): bool
    {
        return $this->discordConfigured() && filled($group->discord_webhook_url);
    }

    private function syncNotificationSettings(Group $group, Request $request): void
    {
        if (! $request->boolean('notification_settings_submitted')) {
            return;
        }

        if (! $this->matrixNotificationsAvailable($group) && ! $this->discordNotificationsAvailable($group)) {
            return;
        }

        $modes = [];
        if ($this->matrixNotificationsAvailable($group)) {
            $modes[] = $request->input('matrix_notifications_mode', $group->matrix_notifications_mode);
        }
        if ($this->discordNotificationsAvailable($group)) {
            $modes[] = $request->input('discord_notifications_mode', $group->discord_notifications_mode);
        }

        foreach (GroupNotificationEvents::all() as $event) {
            if ($event === GroupNotificationEvents::OPEN_RIDES && ! in_array('group_and_open', $modes, true)) {
                continue;
            }

            GroupNotificationSetting::updateOrCreate(
                ['group_id' => $group->id, 'event' => $event],
                ['enabled' => $request->boolean("notification_settings.$event")]
            );
        }
    }

    private function matrixConfigured(): bool
    {
        return config('groups.matrix_notifications', true)
            && $this->matrixConnectionConfigured();
    }

    private function matrixConnectionConfigured(): bool
    {
        return trim((string) config('services.matrix.homeserver_url')) !== ''
            && trim((string) config('services.matrix.username')) !== ''
            && trim((string) config('services.matrix.password')) !== '';
    }

    private function systemNotificationsConfigured(): bool
    {
        if (! config('groups.system_notifications', false)) {
            return false;
        }

        $discordConfigured = trim((string) config('services.discord.webhook_url')) !== '';
        $matrixConfigured = $this->matrixConnectionConfigured()
            && (array) config('services.matrix.room_ids', []) !== [];

        return $discordConfigured || $matrixConfigured;
    }

    private function seedDefaultPermissions(int $groupId): void
    {
        $permissionIds = Permission::whereIn('slug', [
            'allow_route_comments', 'allow_ride_comments', 'allow_route_ratings', 'allow_group_ride_creation', 'allow_group_route_creation',
        ])->pluck('id');

        foreach ($permissionIds as $permissionId) {
            GroupPermission::create([
                'group_id' => $groupId,
                'permission_id' => $permissionId,
                'allowed' => true,
            ]);
        }
    }

    private function setPermission(int $groupId, string $slug, bool $allowed): void
    {
        $permissionId = Permission::where('slug', $slug)->value('id');
        if (! $permissionId) {
            return;
        }

        GroupPermission::updateOrCreate(
            ['group_id' => $groupId, 'permission_id' => $permissionId],
            ['allowed' => $allowed]
        );
    }

    private function uniqueSlug(string $slug): string
    {
        $base = $slug ?: 'group';
        $candidate = $base;
        $i = 2;
        while (Group::where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$i;
            $i++;
        }

        return $candidate;
    }
}
