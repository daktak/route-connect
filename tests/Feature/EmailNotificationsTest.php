<?php

namespace Tests\Feature;

use App\Mail\InstantNotificationEmail;
use App\Mail\NotificationDigest;
use App\Models\Route;
use App\Models\RouteComment;
use App\Models\User;
use App\Models\UserEmailNotificationPreference;
use App\Notifications\NewComment;
use App\Notifications\RideJoined;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_email_preferences_are_saved(): void
    {
        $this->configureMail();

        $user = User::factory()->create(['email_notifications' => true]);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'email_notifications' => 1,
            'email_digest_frequency' => 'daily',
            'email_categories_submitted' => 1,
            'email_categories' => ['ride_joined'],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email_digest_frequency' => 'daily']);
        $this->assertDatabaseHas('user_email_notification_preferences', [
            'user_id' => $user->id,
            'category' => 'ride_joined',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('user_email_notification_preferences', [
            'user_id' => $user->id,
            'category' => 'ride_invitations',
            'enabled' => false,
        ]);
    }

    public function test_only_ride_invitations_are_enabled_by_default(): void
    {
        $user = User::factory()->create(['email_notifications' => true]);

        $this->assertTrue($user->wantsEmailCategory('ride_invitations'));
        $this->assertFalse($user->wantsEmailCategory('route_comments'));
        $this->assertFalse($user->wantsEmailCategory('ride_joined'));
    }

    public function test_read_notifications_are_excluded_from_digest(): void
    {
        $this->configureMail();
        config(['notifications.email_digest.daily_hour' => 0]);
        Mail::fake();

        $user = User::factory()->create([
            'email_notifications' => true,
            'email_digest_frequency' => 'daily',
        ]);
        UserEmailNotificationPreference::create([
            'user_id' => $user->id,
            'category' => 'ride_joined',
            'enabled' => true,
        ]);

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => RideJoined::class,
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Read', 'message' => 'Already read', 'url' => 'https://example.test/rides/1']),
            'read_at' => now(),
            'emailed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('notifications:send-email-digests')->assertSuccessful();

        Mail::assertNotQueued(NotificationDigest::class, fn (NotificationDigest $mail) => $mail->user->is($user));
    }

    public function test_email_preferences_are_hidden_without_global_gate_and_mail_config(): void
    {
        $user = User::factory()->create();

        config(['notifications.email_enabled' => false]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('Email digest');

        $this->configureMail();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Email digest');
    }

    public function test_unchecking_master_email_switch_preserves_category_preferences(): void
    {
        $user = User::factory()->create(['email_notifications' => true]);
        UserEmailNotificationPreference::create([
            'user_id' => $user->id,
            'category' => 'ride_joined',
            'enabled' => true,
        ]);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'email_notifications' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->email_notifications);
        $this->assertTrue($user->emailNotificationPreference('ride_joined'));
    }

    public function test_digest_labels_use_configured_schedule(): void
    {
        $this->configureMail();
        config([
            'notifications.email_digest.daily_hour' => 6,
            'notifications.email_digest.weekly_day' => 'monday',
            'notifications.email_digest.weekly_hour' => 7,
            'notifications.email_digest.timezone' => 'UTC',
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('6:00 AM')
            ->assertSee('Monday')
            ->assertSee('7:00 AM')
            ->assertSee('Digest times use UTC');
    }

    public function test_instant_email_is_sent_for_enabled_category(): void
    {
        $this->configureMail();
        Mail::fake();

        $owner = User::factory()->create(['email_notifications' => true]);
        $author = User::factory()->create();
        UserEmailNotificationPreference::create([
            'user_id' => $owner->id,
            'category' => 'route_comments',
            'enabled' => true,
        ]);

        $route = Route::create(['user_id' => $owner->id, 'name' => 'Email Route']);
        $comment = RouteComment::create([
            'route_id' => $route->id,
            'user_id' => $author->id,
            'content' => 'Email me',
        ]);

        $owner->notify(new NewComment($route, $comment, $author));

        Mail::assertQueued(InstantNotificationEmail::class, function (InstantNotificationEmail $mail) {
            $html = $mail->render();

            return str_contains($html, 'Email me')
                && str_contains($html, 'control your email settings')
                && str_contains($html, route('profile.edit'));
        });
        $this->assertNotNull($owner->notifications()->first()->emailed_at);
    }

    public function test_instant_email_is_not_sent_when_global_gate_is_off(): void
    {
        $this->configureMail();
        config(['notifications.email_enabled' => false]);
        Mail::fake();

        $owner = User::factory()->create(['email_notifications' => true]);
        $author = User::factory()->create();
        UserEmailNotificationPreference::create([
            'user_id' => $owner->id,
            'category' => 'route_comments',
            'enabled' => true,
        ]);

        $route = Route::create(['user_id' => $owner->id, 'name' => 'Email Route']);
        $comment = RouteComment::create([
            'route_id' => $route->id,
            'user_id' => $author->id,
            'content' => 'Email me',
        ]);

        $owner->notify(new NewComment($route, $comment, $author));

        Mail::assertNothingQueued();
        $this->assertNull($owner->notifications()->first()->emailed_at);
    }

    public function test_daily_digest_sends_once_and_excludes_instant_email(): void
    {
        $this->configureMail();
        config(['notifications.email_digest.daily_hour' => 0]);
        Mail::fake();

        $user = User::factory()->create([
            'email_notifications' => true,
            'email_digest_frequency' => 'daily',
        ]);
        $this->assertFalse($user->wantsEmailCategory('ride_joined'));

        DB::table('notifications')->insert([
            [
                'id' => (string) Str::uuid(),
                'type' => RideJoined::class,
                'notifiable_type' => (new User)->getMorphClass(),
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Ride joined', 'message' => 'Someone joined', 'url' => 'https://example.test/rides/1']),
                'read_at' => null,
                'emailed_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => RideJoined::class,
                'notifiable_type' => (new User)->getMorphClass(),
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Already emailed', 'message' => 'Instant email', 'url' => 'https://example.test/rides/2']),
                'read_at' => null,
                'emailed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->artisan('notifications:send-email-digests')->assertSuccessful();

        Mail::assertQueued(NotificationDigest::class, fn (NotificationDigest $mail) => collect($mail->groups)->sum(fn ($group) => count($group['items'])) === 1);
        $this->assertDatabaseHas('email_digest_logs', ['user_id' => $user->id]);
        $this->assertNotNull(DB::table('notifications')->where('notifiable_id', $user->id)->value('emailed_at'));

        Mail::fake();
        $this->artisan('notifications:send-email-digests')->assertSuccessful();
        Mail::assertNotQueued(NotificationDigest::class, fn (NotificationDigest $mail) => $mail->user->is($user));
    }

    private function configureMail(): void
    {
        config([
            'notifications.email_enabled' => true,
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.smtp.host' => 'smtp.example.test',
        ]);
    }
}
