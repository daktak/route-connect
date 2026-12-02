<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ride_attendees', function (Blueprint $table) {
            $table->foreignId('start_meeting_point_id')
                ->nullable()
                ->constrained('ride_meeting_points')
                ->nullOnDelete();

            $table->index('start_meeting_point_id');
        });
    }

    public function down(): void
    {
        Schema::table('ride_attendees', function (Blueprint $table) {
            $table->dropForeign(['start_meeting_point_id']);
            $table->dropIndex(['start_meeting_point_id']);
            $table->dropColumn('start_meeting_point_id');
        });
    }
};
