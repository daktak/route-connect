<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_rides', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->string('visibility')->default('open');

            $table->index(['group_id', 'visibility']);
        });
    }

    public function down(): void
    {
        Schema::table('group_rides', function (Blueprint $table) {
            $table->dropForeign(['group_id']);
            $table->dropIndex(['group_id', 'visibility']);
            $table->dropColumn(['group_id', 'visibility']);
        });
    }
};
