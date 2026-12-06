<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_invitations', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('email')->nullable()->after('user_id');
            $table->index('email');
        });

        Schema::table('ride_invitations', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('email')->nullable()->after('user_id');
            $table->timestamp('expires_at')->nullable()->after('token');
            $table->index('email');
        });

        DB::statement('CREATE UNIQUE INDEX group_invitations_pending_email_unique ON group_invitations (group_id, lower(email)) WHERE accepted_at IS NULL AND declined_at IS NULL AND email IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX ride_invitations_pending_email_unique ON ride_invitations (group_ride_id, lower(email)) WHERE accepted_at IS NULL AND declined_at IS NULL AND email IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS group_invitations_pending_email_unique');
        DB::statement('DROP INDEX IF EXISTS ride_invitations_pending_email_unique');

        Schema::table('group_invitations', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropColumn('email');
        });

        Schema::table('ride_invitations', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropColumn(['email', 'expires_at']);
        });
    }
};
