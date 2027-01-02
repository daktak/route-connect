<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\TestPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendTestPushTest extends TestCase
{
    use RefreshDatabase;

    private function enablePush(): void
    {
        config([
            'notifications.push_enabled' => true,
            'webpush.vapid.public_key' => 'test',
            'webpush.vapid.private_key' => 'test',
            'webpush.vapid.subject' => 'mailto:test@example.com',
        ]);
    }

    public function test_command_fails_when_user_not_found(): void
    {
        $this->artisan('notifications:send-test-push', ['user' => 'missing@example.com'])
            ->assertFailed();
    }

    public function test_command_fails_when_push_not_available(): void
    {
        config(['notifications.push_enabled' => false]);

        $user = User::factory()->create();

        $this->artisan('notifications:send-test-push', ['user' => $user->id])
            ->assertFailed();
    }

    public function test_command_sends_test_push_notification_to_user(): void
    {
        Notification::fake();
        $this->enablePush();

        $user = User::factory()->create(['push_notifications' => true]);

        $this->artisan('notifications:send-test-push', ['user' => $user->id])
            ->assertSuccessful();

        Notification::assertSentTo($user, TestPush::class);
    }

    public function test_command_resolves_user_by_email(): void
    {
        Notification::fake();
        $this->enablePush();

        $user = User::factory()->create(['push_notifications' => true]);

        $this->artisan('notifications:send-test-push', ['user' => $user->email])
            ->assertSuccessful();

        Notification::assertSentTo($user, TestPush::class);
    }

    public function test_command_warns_when_push_category_not_enabled(): void
    {
        Notification::fake();
        $this->enablePush();

        $user = User::factory()->create(['push_notifications' => false]);

        $this->artisan('notifications:send-test-push', ['user' => $user->id])
            ->assertSuccessful()
            ->expectsOutput('Push not enabled for category ride_invitations.');
    }
}
