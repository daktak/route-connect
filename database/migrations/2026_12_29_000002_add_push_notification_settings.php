<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'push_notifications')) {
                $table->boolean('push_notifications')->default(false)->after('email_notifications');
            }
        });

        if (! Schema::hasTable('user_push_notification_preferences')) {
            Schema::create('user_push_notification_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('category', 100);
                $table->boolean('enabled')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'category']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_push_notification_preferences');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'push_notifications')) {
                $table->dropColumn('push_notifications');
            }
        });
    }
};
