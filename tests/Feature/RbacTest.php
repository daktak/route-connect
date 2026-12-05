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
use App\Models\UserRole;
use App\Policies\RidePolicy;
use App\Policies\RoutePolicy;
use App\Services\GroupPermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
}
