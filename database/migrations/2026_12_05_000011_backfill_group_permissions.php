<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('slug', [
                'allow_route_comments',
                'allow_route_ratings',
                'allow_group_ride_creation',
                'allow_group_route_creation',
            ])
            ->pluck('id');

        $now = now();

        DB::table('groups')->orderBy('id')->each(function ($group) use ($permissionIds, $now) {
            foreach ($permissionIds as $permissionId) {
                DB::table('group_permissions')->insertOrIgnore([
                    'group_id' => $group->id,
                    'permission_id' => $permissionId,
                    'allowed' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void {}
};
