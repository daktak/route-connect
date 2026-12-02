<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_meeting_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_ride_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->decimal('lat', 10, 8);
            $table->decimal('lng', 11, 8);
            $table->time('meeting_time');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index('group_ride_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_meeting_points');
    }
};
