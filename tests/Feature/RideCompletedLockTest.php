<?php

namespace Tests\Feature;

use App\Events\RideCancelled;
use App\Events\RideChanged;
use App\Events\RideJoined;
use App\Events\RideLeft;
use App\Events\RideReminder;
use App\Jobs\SendDiscordMessage;
use App\Jobs\SendMatrixMessage;
use App\Models\GroupRide;
use App\Models\GroupRideRouteOption;
use App\Models\RideAttendee;
use App\Models\RideInvitation;
use App\Models\Route;
use App\Models\User;
use App\Notifications\NewRideComment;
use App\Notifications\RideChanged as RideChangedNotification;
use App\Notifications\RideInvited;
use App\Notifications\RideLeft as RideLeftNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RideCompletedLockTest extends TestCase
{
    use RefreshDatabase;

    private function makeRoute(User $user, array $attributes = []): Route
    {
        return Route::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Test Route',
            'estimated_time_min' => 60,
            'visibility' => 'public',
            'is_public' => true,
        ], $attributes));
    }

    private function makeRide(User $organizer, array $attributes = []): GroupRide
    {
        $route = $attributes['route_id'] ?? null
            ? Route::find($attributes['route_id'])
            : $this->makeRoute($organizer);

        $ride = GroupRide::create(array_merge([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Test Ride',
            'ride_date' => now()->subHours(2),
            'status' => 'completed',
            'version' => 1,
            'visibility' => 'open',
        ], $attributes));

        GroupRideRouteOption::firstOrCreate([
            'group_ride_id' => $ride->id,
            'route_id' => $ride->route_id,
        ], ['sort_order' => 0]);

        return $ride;
    }

    private function makeAttendee(GroupRide $ride, User $user, string $status = 'confirmed'): RideAttendee
    {
        return RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $user->id,
            'ride_version' => $ride->version,
            'status' => $status,
        ]);
    }

    private function updatePayload(GroupRide $ride, array $overrides = []): array
    {
        return array_merge([
            'route_ids' => [$ride->route_id],
            'title' => $ride->title,
            'ride_date' => $ride->ride_date->copy()->format('Y-m-d\TH:i'),
            'status' => $ride->status,
            'visibility' => $ride->visibility ?? 'open',
        ], $overrides);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        config(['admin.emails' => [$admin->email]]);

        return $admin;
    }

    public static function lockStatuses(): array
    {
        return [['completed'], ['cancelled']];
    }

    #[DataProvider('lockStatuses')]
    public function test_non_creator_non_admin_cannot_edit_or_delete_limited_ride(string $status): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($attendee)->get(route('rides.edit', $ride))->assertForbidden();

        $this->actingAs($attendee)
            ->put(route('rides.update', $ride), $this->updatePayload($ride, ['title' => 'Changed', 'status' => $status]))
            ->assertForbidden();

        $this->actingAs($attendee)
            ->put(route('rides.update', $ride), $this->updatePayload($ride, ['status' => 'cancelled']))
            ->assertForbidden();

        $this->actingAs($attendee)
            ->delete(route('rides.destroy', $ride))
            ->assertForbidden();

        $this->actingAs($organizer)
            ->delete(route('rides.destroy', $ride))
            ->assertForbidden();

        $fresh = $ride->fresh();
        $this->assertSame('Test Ride', $fresh->title);
        $this->assertSame($status, $fresh->status);
    }

    #[DataProvider('lockStatuses')]
    public function test_creator_can_edit_limited_ride_to_change_status_and_new_date(string $status): void
    {
        Http::fake();
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $member = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status, 'ride_date' => now()->subDay()]);

        $this->actingAs($organizer)
            ->get(route('rides.show', $ride))
            ->assertOk()
            ->assertSee(route('rides.edit', $ride));

        $this->actingAs($organizer)
            ->get(route('rides.edit', $ride))
            ->assertOk();

        $newDate = now()->addDays(3)->startOfMinute();

        $this->actingAs($organizer)
            ->put(route('rides.update', $ride), $this->updatePayload($ride, [
                'title' => 'Rescheduled Ride',
                'status' => 'planned',
                'ride_date' => $newDate->copy()->timezone(config('app.default_timezone'))->format('Y-m-d\TH:i'),
            ]))
            ->assertRedirect(route('rides.show', $ride));

        $fresh = $ride->fresh();
        $this->assertSame('planned', $fresh->status);
        $this->assertSame('Rescheduled Ride', $fresh->title);
        $this->assertTrue($fresh->ride_date->gt(now()));

        $this->actingAs($member)
            ->postJson(route('rides.join', $fresh))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($member)
            ->deleteJson(route('rides.leave', $fresh))
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    #[DataProvider('lockStatuses')]
    public function test_admin_can_delete_limited_ride_without_notifications(string $status): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $admin = $this->makeAdmin();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($admin)
            ->delete(route('rides.destroy', $ride))
            ->assertRedirect(route('rides.index'));

        $this->assertDatabaseMissing('group_rides', ['id' => $ride->id]);
        Notification::assertNothingSent();
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);
    }

    #[DataProvider('lockStatuses')]
    public function test_admin_can_reopen_limited_ride_and_it_becomes_editable_and_joinable(string $status): void
    {
        Http::fake();
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $member = User::factory()->create();
        $admin = $this->makeAdmin();
        $ride = $this->makeRide($organizer, ['status' => $status, 'ride_date' => now()->subDay()]);

        $this->actingAs($admin)
            ->put(route('rides.update', $ride), $this->updatePayload($ride, ['status' => 'planned']))
            ->assertRedirect(route('rides.show', $ride));

        $this->assertSame('planned', $ride->fresh()->status);

        $this->actingAs($organizer)->get(route('rides.edit', $ride))->assertOk();

        $this->actingAs($organizer)
            ->put(route('rides.update', $ride), $this->updatePayload($ride->fresh(), ['title' => 'Reopened Ride', 'status' => 'planned']))
            ->assertRedirect(route('rides.show', $ride));

        $this->assertSame('Reopened Ride', $ride->fresh()->title);

        $this->actingAs($member)
            ->postJson(route('rides.join', $ride->fresh()))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($member)
            ->deleteJson(route('rides.leave', $ride->fresh()))
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    #[DataProvider('lockStatuses')]
    public function test_limited_ride_blocks_join_toggle_and_leave(string $status): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $member = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($member)
            ->postJson(route('rides.join', $ride))
            ->assertForbidden();
        $this->assertDatabaseMissing('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $member->id,
        ]);

        $this->actingAs($attendee)
            ->postJson(route('rides.join', $ride))
            ->assertForbidden();
        $this->assertDatabaseHas('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $attendee->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($attendee)
            ->deleteJson(route('rides.leave', $ride))
            ->assertForbidden();
        $this->assertDatabaseHas('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $attendee->id,
        ]);

        Notification::assertNothingSent();
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);
    }

    #[DataProvider('lockStatuses')]
    public function test_limited_ride_blocks_start_meeting_point_changes(string $status): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $attendeeRow = $this->makeAttendee($ride, $attendee);
        $point = $ride->meetingPoints()->create([
            'name' => 'Second stop',
            'lat' => -37.81,
            'lng' => 144.96,
            'meeting_time' => '08:00',
            'sort_order' => 1,
        ]);

        $this->actingAs($attendee)
            ->putJson(route('rides.start-meeting-point', $ride), ['start_meeting_point_id' => $point->id])
            ->assertUnprocessable();

        $this->assertNull($attendeeRow->fresh()->start_meeting_point_id);
    }

    #[DataProvider('lockStatuses')]
    public function test_limited_ride_blocks_invitations_and_invite_accept(string $status): void
    {
        Notification::fake();

        $organizer = User::factory()->create();
        $invitee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status, 'visibility' => 'invite_only']);

        $this->actingAs($organizer)
            ->post(route('rides.invitations.store', $ride), ['user_id' => $invitee->id])
            ->assertForbidden();

        Notification::assertNotSentTo($invitee, RideInvited::class);

        $invitation = RideInvitation::create([
            'group_ride_id' => $ride->id,
            'user_id' => $invitee->id,
            'invited_by' => $organizer->id,
            'token' => RideInvitation::generateToken(),
            'expires_at' => now()->addDays(14),
        ]);

        $this->actingAs($invitee)
            ->post(route('ride-invitations.accept', $invitation))
            ->assertForbidden();

        $this->assertDatabaseMissing('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $invitee->id,
        ]);
    }

    #[DataProvider('lockStatuses')]
    public function test_manual_completion_does_not_send_changed_or_invitation_notifications(string $status): void
    {
        Http::fake();
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $invitee = User::factory()->create();
        $newRoute = $this->makeRoute($organizer, ['name' => 'Other Route']);
        $ride = $this->makeRide($organizer, [
            'status' => 'planned',
            'ride_date' => now()->addDays(2),
        ]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($organizer)
            ->put(route('rides.update', $ride), $this->updatePayload($ride, [
                'route_ids' => [$newRoute->id],
                'status' => $status,
                'invited_user_ids' => [$invitee->id],
            ]))
            ->assertRedirect($status === 'completed' ? route('rides.show', $ride) : route('rides.index'));

        $this->assertSame($status, $ride->fresh()->status);

        Notification::assertNotSentTo($attendee, RideChangedNotification::class);
        Notification::assertNotSentTo($invitee, RideInvited::class);
        Notification::assertNothingSent();
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);
        $this->assertDatabaseMissing('ride_invitations', [
            'group_ride_id' => $ride->id,
            'user_id' => $invitee->id,
        ]);
    }

    #[DataProvider('lockStatuses')]
    public function test_non_comment_ride_events_emit_nothing_for_limited_ride(string $status): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);
        $attendeeModel = $ride->attendees()->with('user')->where('user_id', $attendee->id)->first();

        event(new RideJoined($ride, $attendee));
        event(new RideLeft($ride, $attendee));
        event(new RideChanged($ride, 'Changed', collect([$attendeeModel]), $organizer));
        event(new RideCancelled($ride, 'Cancelled', collect([$attendeeModel])));
        event(new RideReminder($ride, collect([$attendee, $organizer])));

        Notification::assertNothingSent();
        Queue::assertNotPushed(SendDiscordMessage::class);
        Queue::assertNotPushed(SendMatrixMessage::class);

        $activeRide = $this->makeRide($organizer, ['status' => 'planned', 'ride_date' => now()->addDay()]);
        event(new RideJoined($activeRide, $attendee));

        Notification::assertSentTo($organizer, \App\Notifications\RideJoined::class);
    }

    #[DataProvider('lockStatuses')]
    public function test_comments_and_comment_notifications_work_on_limited_ride(string $status): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($attendee)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'Great ride!'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('ride_comments', [
            'ride_id' => $ride->id,
            'user_id' => $attendee->id,
            'content' => 'Great ride!',
        ]);

        Notification::assertSentTo($organizer, NewRideComment::class);
        Queue::assertPushed(SendDiscordMessage::class);
        Queue::assertPushed(SendMatrixMessage::class);
    }

    #[DataProvider('lockStatuses')]
    public function test_show_page_hides_calendar_and_join_controls_for_limited_ride(string $status): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($attendee)
            ->get(route('rides.show', $ride))
            ->assertOk()
            ->assertDontSee('Add to calendar')
            ->assertDontSee('Google Calendar')
            ->assertDontSee('rideJoin(')
            ->assertSee('This ride is '.$status.'.')
            ->assertSee('Write a comment...');
    }

    #[DataProvider('lockStatuses')]
    public function test_ride_card_hides_join_button_for_limited_ride(string $status): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $limitedRide = $this->makeRide($organizer, ['status' => $status]);
        $this->makeAttendee($limitedRide, $attendee);
        $limitedRide->load(['route', 'attendees.user', 'group']);

        $upcomingRide = $this->makeRide($organizer, ['status' => 'planned', 'ride_date' => now()->addDay()]);
        $upcomingRide->load(['route', 'attendees.user', 'group']);

        $this->actingAs($attendee);

        $limitedHtml = view('rides.partials.ride-card', ['ride' => $limitedRide])->render();
        $upcomingHtml = view('rides.partials.ride-card', ['ride' => $upcomingRide])->render();

        $this->assertStringNotContainsString('rideJoin(', $limitedHtml);
        $this->assertStringContainsString('rideJoin(', $upcomingHtml);
    }

    public function test_non_completed_ride_leave_authorization_and_response_codes(): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $nonAttendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => 'planned', 'ride_date' => now()->addDay()]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($nonAttendee)
            ->deleteJson(route('rides.leave', $ride))
            ->assertUnprocessable();

        $this->actingAs($attendee)
            ->deleteJson(route('rides.leave', $ride))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $attendee->id,
        ]);
        Notification::assertSentTo($organizer, RideLeftNotification::class);
    }

    public function test_show_page_keeps_calendar_and_join_controls_for_upcoming_ride(): void
    {
        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $ride = $this->makeRide($organizer, ['status' => 'planned', 'ride_date' => now()->addDay()]);
        $this->makeAttendee($ride, $attendee);

        $this->actingAs($attendee)
            ->get(route('rides.show', $ride))
            ->assertOk()
            ->assertSee('Add to calendar (.ics)')
            ->assertSee('Google Calendar')
            ->assertSee('rideJoin(', false)
            ->assertDontSee('This ride is planned.');
    }

    public function test_non_completed_invite_only_ride_still_allows_invitations_and_accept(): void
    {
        Notification::fake();

        $organizer = User::factory()->create();
        $invitee = User::factory()->create();
        $ride = $this->makeRide($organizer, [
            'visibility' => 'invite_only',
            'status' => 'planned',
            'ride_date' => now()->addDay(),
        ]);

        $this->actingAs($organizer)
            ->post(route('rides.invitations.store', $ride), ['user_id' => $invitee->id])
            ->assertRedirect();

        Notification::assertSentTo($invitee, RideInvited::class);

        $invitation = RideInvitation::where('group_ride_id', $ride->id)->where('user_id', $invitee->id)->firstOrFail();

        $this->actingAs($invitee)
            ->post(route('ride-invitations.accept', $invitation))
            ->assertRedirect(route('rides.show', $ride));

        $this->assertDatabaseHas('ride_attendees', [
            'group_ride_id' => $ride->id,
            'user_id' => $invitee->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_mark_past_completed_locks_ride_end_to_end(): void
    {
        Notification::fake();
        Queue::fake();

        $organizer = User::factory()->create();
        $attendee = User::factory()->create();
        $route = $this->makeRoute($organizer, ['estimated_time_min' => 60]);
        $ride = $this->makeRide($organizer, [
            'route_id' => $route->id,
            'status' => 'planned',
            'ride_date' => now()->subMinutes(90),
        ]);
        $this->makeAttendee($ride, $attendee);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);

        $this->actingAs($organizer)
            ->get(route('rides.edit', $ride->fresh()))
            ->assertOk();

        $this->actingAs($attendee)
            ->put(route('rides.update', $ride->fresh()), $this->updatePayload($ride->fresh(), ['title' => 'Nope']))
            ->assertForbidden();

        $this->actingAs($organizer)
            ->delete(route('rides.destroy', $ride->fresh()))
            ->assertForbidden();

        $this->actingAs($attendee)
            ->deleteJson(route('rides.leave', $ride->fresh()))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->postJson(route('rides.join', $ride->fresh()))
            ->assertForbidden();

        $this->actingAs($attendee)
            ->postJson(route('rides.comments.store', $ride->fresh()), ['content' => 'Fun past ride'])
            ->assertOk();

        Notification::assertSentTo($organizer, NewRideComment::class);
    }
}
