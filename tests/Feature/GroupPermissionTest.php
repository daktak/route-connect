<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupPermission;
use App\Models\GroupRide;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Route;
use App\Models\User;
use App\Policies\GroupPolicy;
use App\Policies\RidePolicy;
use App\Policies\RoutePolicy;
use App\Services\GroupPermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupPermissionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_group_admin_can_manage_members_and_user_can_belong_to_multiple_groups(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $otherMember = User::factory()->create();

        $groupA = $this->makeGroup($admin, 'Group A');
        $groupB = $this->makeGroup($admin, 'Group B');

        $this->addMember($groupA, $member, 'member');
        $this->addMember($groupB, $member, 'admin');
        $this->addMember($groupB, $otherMember, 'member');

        $this->assertTrue($member->isGroupMember($groupA));
        $this->assertTrue($member->isGroupMember($groupB));
        $this->assertFalse($member->isGroupAdmin($groupA));
        $this->assertTrue($member->isGroupAdmin($groupB));
        $this->assertTrue(app(GroupPolicy::class)->manageMembers($member, $groupB));
        $this->assertFalse(app(GroupPolicy::class)->manageMembers($member, $groupA));
        $this->assertSame(2, $member->groups()->count());
    }

    public function test_group_show_renders_after_creation(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Created Group');

        $this->actingAs($admin)
            ->get(route('groups.show', $group))
            ->assertOk()
            ->assertSee('Created Group');
    }

    public function test_group_show_only_shows_group_routes_and_future_group_rides(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Created Group');

        $groupRoute = Route::create(['user_id' => $admin->id, 'name' => 'Group Route', 'group_id' => $group->id]);
        Route::create(['user_id' => $admin->id, 'name' => 'Ungrouped Route']);

        $route = Route::create(['user_id' => $admin->id, 'name' => 'Ride Route']);
        GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Future Group Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'group_id' => $group->id,
            'visibility' => 'open',
        ]);
        GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Past Group Ride',
            'ride_date' => now()->subDay(),
            'status' => 'planned',
            'version' => 1,
            'group_id' => $group->id,
            'visibility' => 'open',
        ]);
        GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $admin->id,
            'title' => 'Ungrouped Future Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => 'open',
        ]);

        $this->actingAs($admin)
            ->get(route('groups.show', $group))
            ->assertOk()
            ->assertSee($groupRoute->name)
            ->assertSee('Future Group Ride')
            ->assertDontSee('Ungrouped Route')
            ->assertDontSee('Past Group Ride')
            ->assertDontSee('Ungrouped Future Ride');
    }

    public function test_matrix_room_id_only_shows_when_matrix_connection_is_configured(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Created Group');
        $group->update(['matrix_room_id' => '!room:example.com']);

        config([
            'services.matrix.homeserver_url' => 'https://matrix.example.com',
            'services.matrix.username' => '@bot:example.com',
            'services.matrix.password' => 'secret',
            'services.matrix.room_ids' => [],
        ]);

        $this->actingAs($admin)
            ->get(route('groups.show', $group))
            ->assertOk()
            ->assertSee('!room:example.com');

        config(['services.matrix.password' => null]);

        $this->actingAs($admin)
            ->get(route('groups.show', $group))
            ->assertOk()
            ->assertDontSee('!room:example.com');
    }

    public function test_unauthorized_access_is_forbidden(): void
    {
        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'Private Group');

        $route = Route::create([
            'user_id' => $admin->id,
            'name' => 'Group Route',
            'is_public' => false,
            'visibility' => 'group',
            'group_id' => $group->id,
        ]);

        $routeForRide = Route::create(['user_id' => $admin->id, 'name' => 'Route']);
        $ride = $this->makeRide($admin, $routeForRide, 'group', $group->id);

        config(['groups.enabled' => true, 'groups.anyone_can_create' => false]);

        $this->actingAs($outsider)->get(route('routes.show', $route))->assertForbidden();
        $this->actingAs($outsider)->get(route('rides.show', $ride))->assertForbidden();
        $this->actingAs($outsider)->get(route('groups.members.index', $group))->assertForbidden();
        $this->actingAs($outsider)->get(route('groups.edit', $group))->assertForbidden();
        $this->actingAs($outsider)->post(route('groups.store'), ['name' => 'Nope'])->assertForbidden();
    }

    public function test_group_admin_bypasses_group_toggles(): void
    {
        $admin = User::factory()->create();
        $group = $this->makeGroup($admin, 'Admins');
        $this->setPermission($group, 'allow_route_comments', false);
        $this->setPermission($group, 'allow_route_ratings', false);
        $this->setPermission($group, 'allow_group_ride_creation', false);
        $this->setPermission($group, 'allow_group_route_creation', false);

        $service = app(GroupPermissionService::class);

        $this->assertTrue($service->canInGroup($admin, $group, 'allow_route_comments'));
        $this->assertTrue($service->canCreateRide($admin, $group));
        $this->assertTrue($service->canCreateRoute($admin, $group));
    }

    public function test_group_permissions_gate_members(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->makeGroup($admin, 'Members');
        $this->addMember($group, $member, 'member');

        $service = app(GroupPermissionService::class);

        $this->setPermission($group, 'allow_route_comments', false);
        $this->setPermission($group, 'allow_route_ratings', false);
        $this->setPermission($group, 'allow_group_ride_creation', false);
        $this->setPermission($group, 'allow_group_route_creation', false);

        $this->assertFalse($service->canInGroup($member, $group, 'allow_route_comments'));
        $this->assertFalse($service->canCreateRide($member, $group));
        $this->assertFalse($service->canCreateRoute($member, $group));

        $this->setPermission($group, 'allow_route_comments', true);
        $this->setPermission($group, 'allow_route_ratings', true);
        $this->setPermission($group, 'allow_group_ride_creation', true);
        $this->setPermission($group, 'allow_group_route_creation', true);

        $this->assertTrue($service->canInGroup($member, $group, 'allow_route_comments'));
        $this->assertTrue($service->canCreateRide($member, $group));
        $this->assertTrue($service->canCreateRoute($member, $group));
    }

    public function test_group_only_route_visibility(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($admin, 'Routes');
        $this->addMember($group, $member, 'member');

        $route = Route::create([
            'user_id' => $admin->id,
            'name' => 'Group route',
            'is_public' => false,
            'visibility' => 'group',
            'group_id' => $group->id,
        ]);

        $policy = app(RoutePolicy::class);

        $this->assertTrue($policy->view($member, $route));
        $this->assertFalse($policy->view($outsider, $route));
        $this->assertTrue($policy->view($admin, $route));
    }

    public function test_ride_visibility(): void
    {
        $organizer = User::factory()->create();
        $member = User::factory()->create();
        $invited = User::factory()->create();
        $outsider = User::factory()->create();
        $group = $this->makeGroup($organizer, 'Rides');
        $this->addMember($group, $member, 'member');

        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Route', 'is_public' => true, 'visibility' => 'public']);
        $policy = app(RidePolicy::class);

        $open = $this->makeRide($organizer, $route, 'open');
        $this->assertTrue($policy->view($outsider, $open));

        $groupOnly = $this->makeRide($organizer, $route, 'group', $group->id);
        $this->assertTrue($policy->view($member, $groupOnly));
        $this->assertFalse($policy->view($outsider, $groupOnly));

        $inviteOnly = $this->makeRide($organizer, $route, 'invite_only');
        $this->assertFalse($policy->view($outsider, $inviteOnly));
        $inviteOnly->invitations()->create(['user_id' => $invited->id, 'invited_by' => $organizer->id]);
        $this->assertTrue($policy->view($invited, $inviteOnly->fresh()));
    }

    public function test_groups_enabled_and_anyone_can_create_flags(): void
    {
        $user = User::factory()->create();
        $policy = app(GroupPolicy::class);

        config(['groups.enabled' => true, 'groups.anyone_can_create' => true]);
        $this->assertTrue($policy->create($user));

        config(['groups.anyone_can_create' => false]);
        $this->assertFalse($policy->create($user));

        config(['groups.enabled' => false, 'groups.anyone_can_create' => true]);
        $this->assertFalse($policy->create($user));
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

    private function addMember(Group $group, User $user, string $role): GroupMember
    {
        return GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $role)->value('id'),
            'joined_at' => now(),
        ]);
    }

    private function setPermission(Group $group, string $slug, bool $allowed): void
    {
        $permissionId = Permission::where('slug', $slug)->value('id');

        GroupPermission::updateOrCreate(
            ['group_id' => $group->id, 'permission_id' => $permissionId],
            ['allowed' => $allowed]
        );
    }

    private function makeRide(User $organizer, Route $route, string $visibility, ?int $groupId = null): GroupRide
    {
        return GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Test ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => 1,
            'visibility' => $visibility,
            'group_id' => $groupId,
        ]);
    }
}
