<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id']);
        });

        $now = now();
        DB::table('roles')->insert([
            ['name' => 'App admin', 'slug' => 'app_admin', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'User', 'slug' => 'user', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Group member', 'slug' => 'member', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Group admin', 'slug' => 'admin', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $permissions = [
            ['name' => 'Route view', 'slug' => 'route.view'],
            ['name' => 'Route create', 'slug' => 'route.create'],
            ['name' => 'Route update', 'slug' => 'route.update'],
            ['name' => 'Route delete', 'slug' => 'route.delete'],
            ['name' => 'Route comment', 'slug' => 'route.comment'],
            ['name' => 'Route comment update', 'slug' => 'route.comment.update'],
            ['name' => 'Route comment delete', 'slug' => 'route.comment.delete'],
            ['name' => 'Route rate', 'slug' => 'route.rate'],
            ['name' => 'Group ride view', 'slug' => 'group_ride.view'],
            ['name' => 'Group ride create', 'slug' => 'group_ride.create'],
            ['name' => 'Group ride update', 'slug' => 'group_ride.update'],
            ['name' => 'Group ride delete', 'slug' => 'group_ride.delete'],
            ['name' => 'Group ride join', 'slug' => 'group_ride.join'],
            ['name' => 'Group ride comment', 'slug' => 'group_ride.comment'],
            ['name' => 'Group ride comment update', 'slug' => 'group_ride.comment.update'],
            ['name' => 'Group ride comment delete', 'slug' => 'group_ride.comment.delete'],
            ['name' => 'Group ride invite', 'slug' => 'group_ride.invite'],
            ['name' => 'Group view', 'slug' => 'group.view'],
            ['name' => 'Group update', 'slug' => 'group.update'],
            ['name' => 'Group delete', 'slug' => 'group.delete'],
            ['name' => 'Group members manage', 'slug' => 'group.members.manage'],
            ['name' => 'Group roles manage', 'slug' => 'group.roles.manage'],
            ['name' => 'Group invitations manage', 'slug' => 'group.invitations.manage'],
            ['name' => 'Group settings update', 'slug' => 'group.settings.update'],
            ['name' => 'Group matrix update', 'slug' => 'group.matrix.update'],
            ['name' => 'Allow route comments', 'slug' => 'allow_route_comments'],
            ['name' => 'Allow route ratings', 'slug' => 'allow_route_ratings'],
            ['name' => 'Allow group ride creation', 'slug' => 'allow_group_ride_creation'],
            ['name' => 'Allow group route creation', 'slug' => 'allow_group_route_creation'],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insert([
                'name' => $permission['name'],
                'slug' => $permission['slug'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $appAdminRoleId = DB::table('roles')->where('slug', 'app_admin')->value('id');
        $allPermissionIds = DB::table('permissions')->pluck('id');
        foreach ($allPermissionIds as $permissionId) {
            DB::table('role_permissions')->insert([
                'role_id' => $appAdminRoleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $groupAdminRoleId = DB::table('roles')->where('slug', 'admin')->value('id');
        $groupAdminPermissionSlugs = [
            'group.view', 'group.update', 'group.members.manage', 'group.roles.manage',
            'group.invitations.manage', 'group.settings.update', 'group.matrix.update',
            'route.create', 'route.update', 'route.delete', 'route.comment', 'route.comment.update', 'route.comment.delete', 'route.rate',
            'group_ride.create', 'group_ride.update', 'group_ride.delete', 'group_ride.comment', 'group_ride.comment.update', 'group_ride.comment.delete', 'group_ride.invite',
            'allow_route_comments', 'allow_route_ratings', 'allow_group_ride_creation', 'allow_group_route_creation',
        ];
        $groupAdminPermissionIds = DB::table('permissions')->whereIn('slug', $groupAdminPermissionSlugs)->pluck('id');
        foreach ($groupAdminPermissionIds as $permissionId) {
            DB::table('role_permissions')->insert([
                'role_id' => $groupAdminRoleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
