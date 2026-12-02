<?php

namespace Tests\Feature;

use App\Models\GroupRide;
use App\Models\GroupRideRouteOption;
use App\Models\RideAttendee;
use App\Models\RideRouteVote;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MarkPastRidesCompletedTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeRoute(User $user, ?int $estimatedTimeMin = null, string $name = 'Route'): Route
    {
        return Route::create([
            'user_id' => $user->id,
            'name' => $name,
            'estimated_time_min' => $estimatedTimeMin,
        ]);
    }

    private function makeRide(User $organizer, Route $route, array $attributes = []): GroupRide
    {
        return GroupRide::create(array_merge([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Ride',
            'ride_date' => now(),
            'status' => 'planned',
            'version' => 1,
        ], $attributes));
    }

    public function test_ride_in_progress_is_not_completed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(59)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('planned', $ride->fresh()->status);
    }

    public function test_ride_past_start_plus_estimated_duration_is_completed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(61)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_ride_exactly_at_start_plus_estimated_duration_is_completed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 90);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(90)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_confirmed_ride_past_end_is_completed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 30);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(31), 'status' => 'confirmed']);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_future_ride_is_untouched(): void
    {
        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->addMinutes(5)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('planned', $ride->fresh()->status);
    }

    public function test_cancelled_and_completed_rides_are_untouched(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $cancelled = $this->makeRide($organizer, $route, ['ride_date' => now()->subHours(2), 'status' => 'cancelled']);
        $completed = $this->makeRide($organizer, $route, ['ride_date' => now()->subHours(2), 'status' => 'completed']);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('completed', $completed->fresh()->status);
    }

    public function test_null_estimated_duration_completes_at_start(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, null);
        $started = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinute()]);
        $future = $this->makeRide($organizer, $route, ['ride_date' => now()->addMinute()]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $started->fresh()->status);
        $this->assertSame('planned', $future->fresh()->status);
    }

    public function test_zero_estimated_duration_completes_at_start(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 0);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinute()]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_negative_estimated_duration_is_clamped_to_start(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, -30);
        $started = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinute()]);
        $future = $this->makeRide($organizer, $route, ['ride_date' => now()->addMinute()]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $started->fresh()->status);
        $this->assertSame('planned', $future->fresh()->status);
    }

    public function test_long_estimated_duration_keeps_ride_in_progress(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 240);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(90)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('planned', $ride->fresh()->status);
    }

    public function test_multi_route_ride_without_votes_uses_primary_route_duration(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $primary = $this->makeRoute($organizer, 60, 'Primary');
        $other = $this->makeRoute($organizer, 600, 'Other');
        $ride = $this->makeRide($organizer, $primary, ['ride_date' => now()->subMinutes(90)]);

        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $primary->id, 'sort_order' => 0]);
        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $other->id, 'sort_order' => 1]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_most_voted_route_duration_is_used(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $primary = $this->makeRoute($organizer, 60, 'Primary');
        $voted = $this->makeRoute($organizer, 240, 'Voted');
        $ride = $this->makeRide($organizer, $primary, ['ride_date' => now()->subMinutes(90)]);

        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $primary->id, 'sort_order' => 0]);
        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $voted->id, 'sort_order' => 1]);

        RideRouteVote::create([
            'group_ride_id' => $ride->id,
            'route_id' => $voted->id,
            'user_id' => $organizer->id,
            'ride_version' => $ride->version,
        ]);

        // 90 minutes in: past primary's 60 min end, but voted 240-min route is still in progress.
        $this->artisan('rides:mark-past-completed')->assertSuccessful();
        $this->assertSame('planned', $ride->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-01-15 16:30:00', 'UTC')); // start + 241 min
        $this->artisan('rides:mark-past-completed')->assertSuccessful();
        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_vote_tie_breaks_to_lowest_sort_order(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $voter = User::factory()->create();
        $first = $this->makeRoute($organizer, 60, 'First');
        $second = $this->makeRoute($organizer, 600, 'Second');
        $ride = $this->makeRide($organizer, $first, ['ride_date' => now()->subMinutes(90)]);

        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $first->id, 'sort_order' => 0]);
        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $second->id, 'sort_order' => 1]);

        RideRouteVote::create(['group_ride_id' => $ride->id, 'route_id' => $first->id, 'user_id' => $organizer->id, 'ride_version' => $ride->version]);
        RideRouteVote::create(['group_ride_id' => $ride->id, 'route_id' => $second->id, 'user_id' => $voter->id, 'ride_version' => $ride->version]);

        // Tie 1-1: lowest sort_order (primary, 60 min) leads -> completed at start + 60.
        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_votes_on_old_ride_version_are_ignored(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $primary = $this->makeRoute($organizer, 60, 'Primary');
        $other = $this->makeRoute($organizer, 600, 'Other');
        $ride = $this->makeRide($organizer, $primary, ['ride_date' => now()->subMinutes(90), 'version' => 1]);

        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $primary->id, 'sort_order' => 0]);
        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $other->id, 'sort_order' => 1]);

        RideRouteVote::create(['group_ride_id' => $ride->id, 'route_id' => $other->id, 'user_id' => $organizer->id, 'ride_version' => 0]);

        // Vote is on version 0; current version is 1 -> fallback to primary (60 min).
        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_dry_run_reports_without_updating(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(61)]);

        $this->artisan('rides:mark-past-completed', ['--dry-run' => true])
            ->expectsOutput('Would mark 1 ride(s) as completed.')
            ->assertSuccessful();

        $this->assertSame('planned', $ride->fresh()->status);
    }

    public function test_output_message_and_count(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(61)]);
        $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(61), 'status' => 'confirmed']);
        $this->makeRide($organizer, $route, ['ride_date' => now()->subMinute()]); // in progress

        $this->artisan('rides:mark-past-completed')
            ->expectsOutput('Marked 2 ride(s) as completed.')
            ->assertSuccessful();
    }

    public function test_attendees_and_votes_are_retained_and_version_unchanged(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $primary = $this->makeRoute($organizer, 60, 'Primary');
        $other = $this->makeRoute($organizer, 60, 'Other');
        $ride = $this->makeRide($organizer, $primary, ['ride_date' => now()->subMinutes(61)]);

        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $primary->id, 'sort_order' => 0]);
        GroupRideRouteOption::create(['group_ride_id' => $ride->id, 'route_id' => $other->id, 'sort_order' => 1]);

        $attendee = RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $organizer->id,
            'ride_version' => $ride->version,
            'status' => 'confirmed',
        ]);

        RideRouteVote::create(['group_ride_id' => $ride->id, 'route_id' => $other->id, 'user_id' => $organizer->id, 'ride_version' => $ride->version]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $fresh = $ride->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame(1, $fresh->version);
        $this->assertSame(1, $fresh->attendees()->whereKey($attendee->id)->where('status', 'confirmed')->count());
        $this->assertSame(1, $fresh->votes()->count());
    }

    public function test_completion_is_idempotent(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        $ride = $this->makeRide($organizer, $route, ['ride_date' => now()->subMinutes(61)]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();
        $this->artisan('rides:mark-past-completed')->expectsOutput('Marked 0 ride(s) as completed.')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }

    public function test_boundary_compares_utc_instant_not_ride_local_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'UTC'));

        $organizer = User::factory()->create();
        $route = $this->makeRoute($organizer, 60);
        // 11:00 UTC start + 60 min = 12:00 UTC end, regardless of ride timezone.
        $ride = $this->makeRide($organizer, $route, [
            'ride_date' => Carbon::parse('2026-01-15 11:00:00', 'UTC'),
            'timezone' => 'Australia/Melbourne',
        ]);

        $this->artisan('rides:mark-past-completed')->assertSuccessful();

        $this->assertSame('completed', $ride->fresh()->status);
    }
}
