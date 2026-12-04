<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_ride_id')->constrained('group_rides')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token')->unique()->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamps();

            $table->unique(['group_ride_id', 'user_id']);
            $table->index('group_ride_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_invitations');
    }
};
