<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->string('visibility')->default('public');

            $table->index(['group_id', 'visibility']);
        });

        DB::table('routes')->where('is_public', true)->update(['visibility' => 'public']);
        DB::table('routes')->where('is_public', false)->update(['visibility' => 'private', 'is_public' => false]);
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->dropForeign(['group_id']);
            $table->dropIndex(['group_id', 'visibility']);
            $table->dropColumn(['group_id', 'visibility']);
        });
    }
};
