<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email_digest_frequency')->default('none');
            $table->timestamp('email_digest_last_sent_at')->nullable();
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->timestamp('emailed_at')->nullable();
            $table->index('emailed_at');
        });

        Schema::create('user_email_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->boolean('enabled')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'category']);
        });

        Schema::create('email_digest_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->unsignedInteger('notification_count')->default(0);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['user_id', 'period_start', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_digest_logs');
        Schema::dropIfExists('user_email_notification_preferences');

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['emailed_at']);
            $table->dropColumn('emailed_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_digest_frequency', 'email_digest_last_sent_at']);
        });
    }
};
