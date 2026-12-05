<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('group_notification_settings')->where('event', 'comments')->get();

        foreach ($rows as $row) {
            $exists = DB::table('group_notification_settings')
                ->where('group_id', $row->group_id)
                ->where('event', 'route_comments')
                ->exists();

            if ($exists) {
                DB::table('group_notification_settings')->where('id', $row->id)->delete();
            } else {
                DB::table('group_notification_settings')->where('id', $row->id)->update(['event' => 'route_comments']);
            }
        }

        $permissionId = DB::table('permissions')->where('slug', 'allow_ride_comments')->value('id');

        if (! $permissionId) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'Allow ride comments',
                'slug' => 'allow_ride_comments',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('groups')->orderBy('id')->each(function ($group) use ($permissionId) {
            DB::table('group_permissions')->insertOrIgnore([
                'group_id' => $group->id,
                'permission_id' => $permissionId,
                'allowed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('slug', 'allow_ride_comments')->value('id');

        if ($permissionId) {
            DB::table('group_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        DB::table('group_notification_settings')
            ->where('event', 'route_comments')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('group_notification_settings as existing')
                    ->whereColumn('existing.group_id', 'group_notification_settings.group_id')
                    ->where('existing.event', 'comments');
            })
            ->update(['event' => 'comments']);
    }
};
