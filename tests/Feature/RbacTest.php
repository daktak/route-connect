<?php

namespace Tests\Feature;

use App\Jobs\SendDiscordMessage;
use App\Jobs\SendMatrixMessage;
use App\Mail\GroupInvitationEmail;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupJoinRequest;
use App\Models\GroupMember;
use App\Models\GroupNotificationSetting;
use App\Models\GroupPermission;
use App\Models\GroupRide;
use App\Models\Permission;
use App\Models\RideAttendee;
use App\Models\RideComment;
use App\Models\RideInvitation;
use App\Models\Role;
use App\Models\Route;
use App\Models\User;
use App\Models\UserRole;
use App\Notifications\GroupJoinRequestApproved;
use App\Notifications\GroupJoinRequestDeclined;
use App\Notifications\GroupJoinRequested;
use App\Notifications\NewRideComment;
use App\Notifications\RideCommentReply;
use App\Policies\GroupPolicy;
use App\Policies\RideCommentPolicy;
use App\Policies\RidePolicy;
use App\Policies\RoutePolicy;
use App\Services\GroupNotificationService;
use App\Services\GroupPermissionService;
use App\Support\GroupNotificationEvents;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use DatabaseTransactions;

    public function test_app_admin_role_grants_permissions(): void
    {
        $user = User::factory()->create();
        $roleId = Role::where('slug', 'app_admin')->value('id');

        UserRole::create(['user_id' => $user->id, 'role_id' => $roleId]);

        $this->assertTrue($user->fresh()->isAdmin());
        $this->assertTrue($user->fresh()->hasPermission('route.update'));
    }

    public function test_group_member_uses_group_role_permissions_and_toggles(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'RBAC Group');
        $this->addMember($group, $member, 'member');

        $service = app(GroupPermissionService::class);

        $this->assertTrue($service->can($member, 'route.view', $group));
        $this->assertFalse($service->can($outsider, 'route.view', $group));

        $permissionId = Permission::where('slug', 'allow_route_comments')->value('id');
        GroupPermission::updateOrCreate(
            ['group_id' => $group->id, 'permission_id' => $permissionId],
            ['allowed' => false]
        );

        $this->assertFalse($service->can($member, 'allow_route_comments', $group));
    }

    public function test_group_route_comment_and_rating_toggles(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Comment Group');
        $this->addMember($group, $member, 'member');

        $route = Route::create([
            'user_id' => $admin->id,
            'name' => 'Group Route',
            'group_id' => $group->id,
        ]);

        $this->setPermission($group, 'allow_route_comments', true);
        $this->setPermission($group, 'allow_route_ratings', true);

        $this->assertTrue(app(RoutePolicy::class)->comment($member, $route));
        $this->assertTrue(app(RoutePolicy::class)->rate($member, $route));

        $this->setPermission($group, 'allow_route_comments', false);
        $this->setPermission($group, 'allow_route_ratings', false);

        $this->assertFalse(app(RoutePolicy::class)->comment($member, $route));
        $this->assertFalse(app(RoutePolicy::class)->rate($member, $route));
    }

    public function test_group_ride_comment_requires_toggle_and_attendance(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Ride Comment Group');
        $this->addMember($group, $member, 'member');

        $route = Route::create(['user_id' => $admin->id, 'name' => 'Ride Route']);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Group Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'group_id' => $group->id,
            'visibility' => 'open',
        ]);
        RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $member->id,
            'ride_version' => 1,
            'status' => 'confirmed',
        ]);

        $this->setPermission($group, 'allow_ride_comments', true);
        $this->assertTrue(app(RideCommentPolicy::class)->create($member, $ride->fresh()));

        $this->setPermission($group, 'allow_ride_comments', false);
        $this->assertFalse(app(RideCommentPolicy::class)->create($member, $ride->fresh()));
    }

    public function test_admin_can_assign_and_clear_app_roles(): void
    {
        $appAdmin = User::factory()->create();
        $target = User::factory()->create();
        $appAdminRoleId = Role::where('slug', 'app_admin')->value('id');
        $userRoleId = Role::where('slug', 'user')->value('id');

        UserRole::create(['user_id' => $appAdmin->id, 'role_id' => $appAdminRoleId]);

        $this->actingAs($appAdmin)->put(route('admin.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'roles_submitted' => 1,
            'roles' => [$userRoleId],
        ])->assertRedirect(route('admin.users.show', $target));

        $this->assertDatabaseHas('user_roles', ['user_id' => $target->id, 'role_id' => $userRoleId]);

        $this->actingAs($appAdmin)->put(route('admin.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'roles_submitted' => 1,
        ])->assertRedirect(route('admin.users.show', $target));

        $this->assertDatabaseMissing('user_roles', ['user_id' => $target->id, 'role_id' => $userRoleId]);
    }

    public function test_group_admin_can_reinvite_a_declined_user(): void
    {
        $admin = User::factory()->create();
        $invited = User::factory()->create();
        $group = $this->makeGroup($admin, 'Reinvite Group');
        $memberRoleId = Role::where('slug', 'member')->value('id');

        $invitation = GroupInvitation::create([
            'group_id' => $group->id,
            'user_id' => $invited->id,
            'role_id' => $memberRoleId,
            'invited_by' => $admin->id,
            'token' => GroupInvitation::generateToken(),
            'declined_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('groups.invitations.store', $group), ['user_id' => $invited->id, 'role' => 'member'])
            ->assertRedirect();

        $invitation->refresh();

        $this->assertNull($invitation->declined_at);
        $this->assertNull($invitation->accepted_at);
        $this->assertTrue($invitation->isPending());
    }

    public function test_last_app_admin_role_cannot_be_removed(): void
    {
        $admin = User::factory()->create();
        $appAdminRoleId = Role::where('slug', 'app_admin')->value('id');
        UserRole::create(['user_id' => $admin->id, 'role_id' => $appAdminRoleId]);

        $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'roles_submitted' => 1,
        ])->assertSessionHasErrors('roles');

        $this->assertDatabaseHas('user_roles', ['user_id' => $admin->id, 'role_id' => $appAdminRoleId]);
    }

    public function test_groups_disabled_hides_group_content_from_members(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Disabled Content');
        $this->addMember($group, $member, 'member');

        $route = Route::create([
            'user_id' => $admin->id,
            'name' => 'Group Route',
            'group_id' => $group->id,
        ]);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Group Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'group_id' => $group->id,
            'visibility' => 'group',
        ]);

        config(['groups.enabled' => false]);

        $this->assertFalse(app(GroupPolicy::class)->view($member, $group));
        $this->assertFalse(app(RoutePolicy::class)->view($member, $route));
        $this->assertFalse(app(RidePolicy::class)->view($member, $ride));
        $this->assertFalse(Route::visibleTo($member)->whereKey($route->id)->exists());
        $this->assertFalse(GroupRide::visibleTo($member)->whereKey($ride->id)->exists());
    }

    public function test_open_route_and_ride_comments_and_ratings_remain_available(): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $outsider = User::factory()->create();
        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Open Route', 'is_public' => true, 'visibility' => 'public']);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Open Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'open',
        ]);
        RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $attendee->id,
            'ride_version' => 1,
            'status' => 'confirmed',
        ]);

        $this->assertTrue(app(RoutePolicy::class)->comment($attendee, $route));
        $this->assertTrue(app(RoutePolicy::class)->rate($attendee, $route));
        $this->assertTrue(app(RideCommentPolicy::class)->create($attendee, $ride->fresh()));
        $this->assertFalse(app(RideCommentPolicy::class)->create($outsider, $ride->fresh()));
    }

    public function test_profile_lists_only_the_users_groups(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $adminGroup = $this->makeGroup($user, 'Alpha Group');
        $memberGroup = $this->makeGroup($other, 'Beta Group');
        $this->addMember($memberGroup, $user, 'member');
        $this->makeGroup($other, 'Hidden Group');

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee($adminGroup->name)
            ->assertSee($memberGroup->name)
            ->assertDontSee('Hidden Group');
    }

    public function test_group_notification_toggles_control_channel_dispatch(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Notification Group');
        $group->update([
            'discord_webhook_url' => 'https://discord.com/api/webhooks/123/token',
            'matrix_room_id' => '!room:example.com',
            'discord_notifications_mode' => 'group',
            'matrix_notifications_mode' => 'group',
        ]);

        config([
            'groups.enabled' => true,
            'groups.discord_notifications' => true,
            'groups.matrix_notifications' => true,
        ]);

        $service = app(GroupNotificationService::class);

        $service->send($group, GroupNotificationEvents::RIDE_CREATED, 'discord', 'matrix');
        Queue::assertPushed(SendDiscordMessage::class, fn ($job) => $job->webhookUrl === $group->discord_webhook_url);
        Queue::assertPushed(SendMatrixMessage::class);

        GroupNotificationSetting::updateOrCreate(
            ['group_id' => $group->id, 'event' => GroupNotificationEvents::RIDE_CREATED],
            ['enabled' => false]
        );

        Queue::fake();
        $service->send($group, GroupNotificationEvents::RIDE_CREATED, 'discord', 'matrix');
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);

        Queue::fake();
        $service->send($group->fresh(), GroupNotificationEvents::RIDE_JOINED, 'discord', 'matrix', true);
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);

        $group->update(['discord_notifications_mode' => 'group_and_open', 'matrix_notifications_mode' => 'group_and_open']);

        Queue::fake();
        $service->send($group->fresh(), GroupNotificationEvents::RIDE_JOINED, 'discord', 'matrix', true);
        Queue::assertPushed(SendDiscordMessage::class, 1);
        Queue::assertPushed(SendMatrixMessage::class, 1);
    }

    public function test_ride_comment_notifies_relevant_users_with_body(): void
    {
        Queue::fake();
        Notification::fake();

        $organizer = User::factory()->create();
        $parentUser = User::factory()->create();
        $attendee = User::factory()->create();
        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Open Route', 'is_public' => true, 'visibility' => 'public']);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Open Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'open',
        ]);
        RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $attendee->id,
            'ride_version' => 1,
            'status' => 'confirmed',
        ]);
        $parent = RideComment::create([
            'ride_id' => $ride->id,
            'user_id' => $parentUser->id,
            'content' => 'Parent comment',
        ]);

        $this->actingAs($attendee)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'The pace was perfect.', 'parent_id' => $parent->id])
            ->assertOk();

        Notification::assertSentTo($parentUser, RideCommentReply::class);
        Notification::assertSentTo($organizer, NewRideComment::class);
        Notification::assertNotSentTo($attendee, NewRideComment::class);

        Queue::assertPushed(SendDiscordMessage::class, fn ($job) => str_contains($job->content, '> The pace was perfect.'));
        Queue::assertPushed(SendMatrixMessage::class, fn ($job) => str_contains($job->content, '> The pace was perfect.'));
    }

    public function test_group_can_forward_group_events_to_system_channels(): void
    {
        Queue::fake();

        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'System Forwarding');
        $group->update([
            'discord_webhook_url' => 'https://discord.com/api/webhooks/group/token',
            'matrix_room_id' => '!group:example.com',
            'include_in_system_notifications' => true,
        ]);

        config([
            'groups.enabled' => true,
            'groups.discord_notifications' => true,
            'groups.matrix_notifications' => true,
            'groups.system_notifications' => true,
            'services.discord.webhook_url' => 'https://discord.com/api/webhooks/system/token',
            'services.matrix.homeserver_url' => 'https://matrix.example.com',
            'services.matrix.username' => '@bot:example.com',
            'services.matrix.password' => 'secret',
            'services.matrix.room_ids' => ['!system:example.com'],
        ]);

        $service = app(GroupNotificationService::class);
        $service->send($group->fresh(), GroupNotificationEvents::RIDE_CREATED, 'discord', 'matrix');

        Queue::assertPushed(SendDiscordMessage::class, fn ($job) => $job->webhookUrl === 'https://discord.com/api/webhooks/group/token');
        Queue::assertPushed(SendDiscordMessage::class, fn ($job) => $job->webhookUrl === null);
        Queue::assertPushed(SendMatrixMessage::class, fn ($job) => $job->roomIds === ['!group:example.com']);
        Queue::assertPushed(SendMatrixMessage::class, fn ($job) => $job->roomIds === null);
    }

    public function test_system_notification_toggle_is_visible_without_group_channels(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'System Only');

        config([
            'groups.system_notifications' => true,
            'services.discord.webhook_url' => 'https://discord.com/api/webhooks/system/token',
            'services.matrix.room_ids' => [],
        ]);

        $this->actingAs($admin)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertSee('Also send group notifications to site-wide Discord/Matrix');

        config(['groups.system_notifications' => false]);

        $this->actingAs($admin)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertDontSee('Also send group notifications to site-wide Discord/Matrix');
    }

    public function test_group_admin_can_invite_unregistered_email(): void
    {
        $this->configureMail();
        Mail::fake();

        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Email Invite Group');

        $this->actingAs($admin)
            ->post(route('groups.invitations.store', $group), ['email' => 'newperson@example.com', 'role' => 'member'])
            ->assertRedirect();

        $invitation = GroupInvitation::where('group_id', $group->id)->firstOrFail();

        $this->assertNull($invitation->user_id);
        $this->assertSame('newperson@example.com', $invitation->email);
        Mail::assertQueued(GroupInvitationEmail::class);
    }

    public function test_email_group_invitation_can_be_accepted_after_signup(): void
    {
        $admin = User::factory()->create();
        $invited = User::factory()->create(['email' => 'invited@example.com']);
        $group = $this->makeGroup($admin, 'Email Accept Group');
        $invitation = GroupInvitation::create([
            'group_id' => $group->id,
            'email' => 'invited@example.com',
            'role_id' => Role::where('slug', 'member')->value('id'),
            'invited_by' => $admin->id,
            'token' => GroupInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
        ]);

        $this->actingAs($invited)
            ->get(route('group-invitations.accept.show', ['invitation' => $invitation, 'token' => $invitation->token]))
            ->assertOk()
            ->assertSee(route('group-invitations.accept', ['invitation' => $invitation, 'token' => $invitation->token]), false);

        $this->actingAs($invited)
            ->post(route('group-invitations.accept', ['invitation' => $invitation, 'token' => $invitation->token]))
            ->assertRedirect(route('groups.show', $group));

        $this->assertTrue($group->isMember($invited->fresh()));
        $this->assertSame($invited->id, $invitation->fresh()->user_id);
    }

    public function test_email_group_invitation_requires_token(): void
    {
        $admin = User::factory()->create();
        $invited = User::factory()->create(['email' => 'invited@example.com']);
        $group = $this->makeGroup($admin, 'Token Group');
        $invitation = GroupInvitation::create([
            'group_id' => $group->id,
            'email' => 'invited@example.com',
            'role_id' => Role::where('slug', 'member')->value('id'),
            'invited_by' => $admin->id,
            'token' => GroupInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
        ]);

        $this->actingAs($invited)
            ->get(route('group-invitations.accept.show', $invitation))
            ->assertNotFound();
    }

    public function test_ride_invitation_email_can_be_accepted(): void
    {
        $organizer = User::factory()->create();
        $invited = User::factory()->create(['email' => 'rider@example.com']);
        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Ride Route']);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Invite Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'invite_only',
        ]);
        $invitation = RideInvitation::create([
            'group_ride_id' => $ride->id,
            'email' => 'rider@example.com',
            'invited_by' => $organizer->id,
            'token' => RideInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
        ]);

        $this->actingAs($invited)
            ->get(route('ride-invitations.accept.show', ['invitation' => $invitation, 'token' => $invitation->token]))
            ->assertOk()
            ->assertSee(route('ride-invitations.accept', ['invitation' => $invitation, 'token' => $invitation->token]), false);

        $this->actingAs($invited)
            ->post(route('ride-invitations.accept', ['invitation' => $invitation, 'token' => $invitation->token]))
            ->assertRedirect(route('rides.show', $ride));

        $this->assertSame($invited->id, $invitation->fresh()->user_id);
        $this->assertNotNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseHas('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $invited->id,
            'ride_version' => $ride->version,
            'status' => 'confirmed',
        ]);
    }

    public function test_email_invites_are_rejected_when_an_account_exists(): void
    {
        $admin = User::factory()->create();
        $existing = User::factory()->create();
        $group = $this->makeGroup($admin, 'Existing Email Group');

        $this->actingAs($admin)
            ->post(route('groups.invitations.store', $group), ['email' => $existing->email])
            ->assertSessionHasErrors('email');

        $route = Route::create(['user_id' => $admin->id, 'name' => 'Invite Route']);
        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Invite Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'invite_only',
        ]);

        $this->actingAs($admin)
            ->post(route('rides.invitations.store', $ride), ['email' => $existing->email])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('group_invitations', ['group_id' => $group->id, 'email' => $existing->email]);
        $this->assertDatabaseMissing('ride_invitations', ['group_ride_id' => $ride->id, 'email' => $existing->email]);
    }

    public function test_email_invites_are_only_available_in_edit_for_invite_only_rides(): void
    {
        $organizer = User::factory()->create();
        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Invite Route']);

        $openRide = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Open Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'open',
        ]);

        $inviteOnlyRide = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Invite Only Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'invite_only',
        ]);

        $this->actingAs($organizer)
            ->get(route('rides.show', $openRide))
            ->assertOk()
            ->assertDontSee('Invite by email');

        $this->actingAs($organizer)
            ->get(route('rides.show', $inviteOnlyRide))
            ->assertOk()
            ->assertDontSee('Invite by email');

        $this->actingAs($organizer)
            ->post(route('rides.invitations.store', $openRide), ['email' => 'rider@example.com'])
            ->assertForbidden();

        $this->actingAs($organizer)
            ->get(route('rides.edit', $inviteOnlyRide))
            ->assertOk()
            ->assertSee('Invite by email');

        $this->assertDatabaseMissing('ride_invitations', ['group_ride_id' => $openRide->id, 'email' => 'rider@example.com']);
    }

    public function test_open_group_policy_allows_immediate_join(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Open Group');
        $group->update(['join_policy' => 'open', 'show_group_name_to_nonmembers' => true]);

        $this->actingAs($user)->get(route('groups.show', $group))->assertOk();
        $this->actingAs($user)->post(route('groups.join', $group))->assertRedirect(route('groups.show', $group));

        $this->assertTrue($group->isMember($user->fresh()));
    }

    public function test_request_group_policy_notifies_admin_and_approval_notifies_user(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Request Group');
        $group->update(['join_policy' => 'request', 'show_group_name_to_nonmembers' => true]);

        $this->actingAs($user)->post(route('groups.join-request', $group), ['message' => 'Please let me in'])->assertRedirect(route('groups.show', $group));

        $joinRequest = GroupJoinRequest::where('group_id', $group->id)->where('user_id', $user->id)->where('status', 'pending')->firstOrFail();

        Notification::assertSentTo($admin, GroupJoinRequested::class);

        $this->actingAs($admin)->post(route('groups.join-requests.approve', [$group, $joinRequest]))->assertRedirect();

        $this->assertTrue($group->isMember($user->fresh()));
        $this->assertSame('approved', $joinRequest->fresh()->status);
        Notification::assertSentTo($user, GroupJoinRequestApproved::class);
    }

    public function test_join_request_cannot_be_duplicated(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Duplicate Request Group');
        $group->update(['join_policy' => 'request', 'show_group_name_to_nonmembers' => true]);

        $this->actingAs($user)->post(route('groups.join-request', $group))->assertRedirect(route('groups.show', $group));
        $this->actingAs($user)->post(route('groups.join-request', $group))->assertForbidden();

        $this->assertSame(1, GroupJoinRequest::where('group_id', $group->id)->where('user_id', $user->id)->count());
    }

    public function test_declined_join_request_notifies_user_and_does_not_add_member(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Decline Request Group');
        $joinRequest = GroupJoinRequest::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'status' => GroupJoinRequest::STATUS_PENDING,
        ]);

        $this->actingAs($admin)->post(route('groups.join-requests.decline', [$group, $joinRequest]))->assertRedirect();

        $this->assertSame(GroupJoinRequest::STATUS_DECLINED, $joinRequest->fresh()->status);
        $this->assertFalse($group->isMember($user->fresh()));
        Notification::assertSentTo($user, GroupJoinRequestDeclined::class);
    }

    public function test_non_admin_cannot_review_join_requests(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Review Group');
        $this->addMember($group, $member, 'member');
        $joinRequest = GroupJoinRequest::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'status' => GroupJoinRequest::STATUS_PENDING,
        ]);

        $this->actingAs($member)->get(route('groups.join-requests.index', $group))->assertForbidden();
        $this->actingAs($member)->post(route('groups.join-requests.approve', [$group, $joinRequest]))->assertForbidden();
    }

    public function test_hidden_group_name_forces_invite_only(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Hidden Join Group');
        $group->update(['join_policy' => 'open', 'show_group_name_to_nonmembers' => false]);

        $this->assertSame('invite', $group->effectiveJoinPolicy());
        $this->actingAs($user)->get(route('groups.show', $group))->assertForbidden();
        $this->actingAs($user)->post(route('groups.join', $group))->assertForbidden();
    }

    public function test_invite_only_group_cannot_be_requested_or_joined(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $group = $this->makeGroup($admin, 'Invite Group');
        $group->update(['join_policy' => 'invite', 'show_group_name_to_nonmembers' => true]);

        $this->actingAs($user)->get(route('groups.show', $group))->assertForbidden();
        $this->actingAs($user)->post(route('groups.join', $group))->assertForbidden();
        $this->actingAs($user)->post(route('groups.join-request', $group))->assertForbidden();
    }

    public function test_group_discord_settings_follow_env_gate(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Discord Group');

        config(['groups.discord_notifications' => false]);

        $this->actingAs($admin)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertDontSee('Discord webhook URL')
            ->assertDontSee('Group notifications');

        config(['groups.discord_notifications' => true]);

        $this->actingAs($admin)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertSee('Discord webhook URL')
            ->assertSee('Group notifications')
            ->assertSee('discordWebhook.trim()', false);

        $group->update(['discord_webhook_url' => 'https://discord.com/api/webhooks/123/token']);

        $this->actingAs($admin)
            ->get(route('groups.edit', $group))
            ->assertOk()
            ->assertSee('Group notifications')
            ->assertSee('Ride created');
    }

    public function test_group_admin_can_update_notification_toggles(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Notification Toggles');

        config([
            'groups.discord_notifications' => true,
            'groups.matrix_notifications' => false,
        ]);
        $group->update(['discord_webhook_url' => 'https://discord.com/api/webhooks/123/token']);

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'discord_webhook_url' => 'https://discord.com/api/webhooks/123/token',
            'discord_notifications_mode' => 'group',
            'notification_settings_submitted' => 1,
            'notification_settings' => [
                GroupNotificationEvents::RIDE_CREATED => 0,
                GroupNotificationEvents::RIDE_JOINED => 1,
            ],
        ])->assertRedirect(route('groups.show', $group));

        $this->assertDatabaseHas('group_notification_settings', ['group_id' => $group->id, 'event' => GroupNotificationEvents::RIDE_CREATED, 'enabled' => false]);
        $this->assertDatabaseHas('group_notification_settings', ['group_id' => $group->id, 'event' => GroupNotificationEvents::RIDE_JOINED, 'enabled' => true]);
    }

    public function test_group_admin_can_set_notification_mode_when_adding_channel(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'New Channel');

        config([
            'groups.discord_notifications' => true,
            'groups.matrix_notifications' => false,
        ]);

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'discord_webhook_url' => 'https://discord.com/api/webhooks/123/token',
            'discord_notifications_mode' => 'group_and_open',
            'notification_settings_submitted' => 1,
            'notification_settings' => [
                GroupNotificationEvents::OPEN_RIDES => 1,
            ],
        ])->assertRedirect(route('groups.show', $group));

        $this->assertSame('group_and_open', $group->fresh()->discord_notifications_mode);
        $this->assertDatabaseHas('group_notification_settings', [
            'group_id' => $group->id,
            'event' => GroupNotificationEvents::OPEN_RIDES,
            'enabled' => true,
        ]);
    }

    public function test_group_creation_accepts_full_settings(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $slug = 'full-group-'.uniqid();

        $this->actingAs($user)->post(route('groups.store'), [
            'name' => 'Full Group',
            'slug' => $slug,
            'description' => 'Description',
            'external_url' => 'https://discord.gg/example',
            'join_policy' => 'open',
            'show_group_name_to_nonmembers' => 1,
            'allow_route_comments' => 0,
            'allow_ride_comments' => 1,
            'allow_route_ratings' => 0,
            'allow_group_ride_creation' => 1,
            'allow_group_route_creation' => 0,
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect();

        $group = Group::where('slug', $slug)->firstOrFail();

        $this->assertSame('https://discord.gg/example', $group->external_url);
        $this->assertSame('open', $group->join_policy);
        $this->assertTrue($group->show_group_name_to_nonmembers);
        $this->assertFalse($group->hasPermission('allow_route_comments'));
        $this->assertTrue($group->hasPermission('allow_ride_comments'));
        $this->assertNotNull($group->logo_path);
        Storage::disk('public')->assertExists($group->logo_path);
    }

    public function test_group_admin_can_upload_replace_and_remove_logo(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Logo Group');

        $this->actingAs($admin)
            ->post(route('groups.logo.update', $group), ['logo' => UploadedFile::fake()->image('logo.png', 100, 100)])
            ->assertRedirect();

        $group->refresh();
        $firstPath = $group->logo_path;

        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $this->actingAs($admin)
            ->post(route('groups.logo.update', $group), ['logo' => UploadedFile::fake()->image('new.webp', 100, 100)])
            ->assertRedirect();

        $group->refresh();
        $secondPath = $group->logo_path;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->actingAs($admin)
            ->delete(route('groups.logo.destroy', $group))
            ->assertRedirect();

        $this->assertNull($group->fresh()->logo_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_non_admin_cannot_change_group_logo(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Logo Permissions');
        $this->addMember($group, $member, 'member');

        $this->actingAs($member)
            ->post(route('groups.logo.update', $group), ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertForbidden();

        $this->assertNull($group->fresh()->logo_path);
    }

    public function test_hidden_group_logo_is_not_rendered_to_nonmembers(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'Hidden Logo');
        $group->update(['show_group_name_to_nonmembers' => false]);

        $this->actingAs($admin)
            ->post(route('groups.logo.update', $group), ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertRedirect();

        $logoUrl = $group->fresh()->logoUrl();

        $this->actingAs($outsider)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertDontSee($logoUrl, false);
    }

    public function test_group_admin_can_set_and_clear_external_link(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Link Group');

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'external_url' => 'https://chat.whatsapp.com/invite-code',
        ])->assertRedirect(route('groups.show', $group));

        $this->assertDatabaseHas('groups', ['id' => $group->id, 'external_url' => 'https://chat.whatsapp.com/invite-code']);

        $this->actingAs($admin)
            ->get(route('groups.show', $group))
            ->assertOk()
            ->assertSee('WhatsApp')
            ->assertSee('https://chat.whatsapp.com/invite-code', false);

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'external_url' => '',
        ])->assertRedirect(route('groups.show', $group));

        $this->assertDatabaseHas('groups', ['id' => $group->id, 'external_url' => null]);
    }

    public function test_group_external_link_rejects_invalid_scheme(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Invalid Link Group');

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'external_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('external_url');

        $this->assertNull($group->fresh()->external_url);
    }

    public function test_group_member_cannot_change_external_link(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Link Permissions');
        $this->addMember($group, $member, 'member');

        $this->actingAs($member)->put(route('groups.update', $group), [
            'name' => $group->name,
            'slug' => $group->slug,
            'external_url' => 'https://discord.gg/invite-code',
        ])->assertForbidden();
    }

    public function test_hidden_group_external_link_is_not_visible_to_nonmembers(): void
    {
        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'Hidden Link Group');
        $group->update([
            'external_url' => 'https://discord.gg/invite-code',
            'show_group_name_to_nonmembers' => false,
        ]);

        $this->assertNull($group->externalUrlFor($outsider));
        $this->assertSame('https://discord.gg/invite-code', $group->externalUrlFor($admin));
    }

    public function test_ride_store_does_not_reference_an_existing_ride(): void
    {
        Queue::fake();
        Notification::fake();

        $user = User::factory()->create();
        $route = Route::create(['user_id' => $user->id, 'name' => 'Store Route', 'is_public' => true, 'visibility' => 'public']);

        $this->actingAs($user)->post(route('rides.store'), [
            'route_ids' => [$route->id],
            'ride_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'title' => 'Stored Ride',
            'visibility' => 'open',
        ])->assertRedirect();

        $this->assertDatabaseHas('group_rides', ['organizer_id' => $user->id, 'title' => 'Stored Ride']);
    }

    public function test_groups_disabled_denies_group_permissions(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Disabled Group');

        config(['groups.enabled' => false]);

        $this->assertFalse(app(GroupPermissionService::class)->can($admin, 'group.view', $group));
    }

    public function test_group_route_and_ride_are_hidden_from_nonmembers(): void
    {
        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'Hidden Group');

        $route = Route::create([
            'user_id' => $admin->id,
            'name' => 'Group Route',
            'is_public' => true,
            'visibility' => 'public',
            'group_id' => $group->id,
        ]);

        $ride = GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Group Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'group_id' => $group->id,
            'visibility' => 'open',
        ]);

        $this->assertFalse($outsider->isAdmin());
        $this->assertSame($group->id, $route->group->id);
        $this->assertFalse($group->isMember($outsider));
        $this->assertFalse(app(GroupPermissionService::class)->canViewRoute($outsider, $route));
        $this->assertFalse(app(RoutePolicy::class)->view($outsider, $route));
        $this->assertFalse(app(RidePolicy::class)->view($outsider, $ride));
    }

    private function configureMail(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.smtp.host' => 'smtp.example.test',
        ]);
    }

    private function makeGroup(User $admin, string $name): Group
    {
        $group = Group::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'created_by' => $admin->id,
        ]);

        $this->addMember($group, $admin, 'admin');

        return $group;
    }

    private function setPermission(Group $group, string $slug, bool $allowed): void
    {
        $permissionId = Permission::where('slug', $slug)->value('id');

        GroupPermission::updateOrCreate(
            ['group_id' => $group->id, 'permission_id' => $permissionId],
            ['allowed' => $allowed]
        );
    }

    private function addMember(Group $group, User $user, string $role): GroupMember
    {
        return GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $role)->value('id'),
            'joined_at' => now(),
        ]);
    }
}
