<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $memberRoleId = DB::table('roles')->where('slug', 'member')->value('id');

        if ($memberRoleId) {
            DB::table('group_members')->whereNull('role_id')->update(['role_id' => $memberRoleId]);
            DB::table('group_invitations')->whereNull('role_id')->update(['role_id' => $memberRoleId]);
        }

        DB::statement('ALTER TABLE group_members ALTER COLUMN role_id SET NOT NULL');
        DB::statement('ALTER TABLE group_invitations ALTER COLUMN role_id SET NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE group_members ALTER COLUMN role_id DROP NOT NULL');
        DB::statement('ALTER TABLE group_invitations ALTER COLUMN role_id DROP NOT NULL');
    }
};
