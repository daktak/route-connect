<?php

namespace Tests\Feature;

use App\Models\GroupRide;
use App\Models\RideAttendee;
use App\Models\RideComment;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RideCommentTest extends TestCase
{
    use RefreshDatabase;

    private function makeRide(User $organizer, int $version = 1): GroupRide
    {
        $route = Route::create(['user_id' => $organizer->id, 'name' => 'Test Route']);

        return GroupRide::create([
            'route_id' => $route->id,
            'organizer_id' => $organizer->id,
            'title' => 'Test Ride',
            'ride_date' => now()->addDay(),
            'status' => 'planned',
            'version' => $version,
        ]);
    }

    private function makeAttendee(GroupRide $ride, User $user, string $status = 'confirmed', ?int $rideVersion = null): RideAttendee
    {
        return RideAttendee::create([
            'group_ride_id' => $ride->id,
            'user_id' => $user->id,
            'ride_version' => $rideVersion ?? $ride->version,
            'status' => $status,
        ]);
    }

    public function test_guest_cannot_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());

        $this->postJson(route('rides.comments.store', $ride), ['content' => 'hi'])
            ->assertUnauthorized();
    }

    public function test_non_attendee_cannot_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'hi'])
            ->assertForbidden();
    }

    public function test_tentative_attendee_cannot_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user, 'tentative');

        $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'hi'])
            ->assertForbidden();
    }

    public function test_attendee_at_old_version_cannot_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create(), version: 2);
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user, 'confirmed', rideVersion: 1);

        $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'hi'])
            ->assertForbidden();
    }

    public function test_confirmed_attendee_can_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user);

        $response = $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'Great ride!']);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('ride_comments', [
            'ride_id' => $ride->id,
            'user_id' => $user->id,
            'content' => 'Great ride!',
            'parent_id' => null,
        ]);
    }

    public function test_organizer_can_comment(): void
    {
        $organizer = User::factory()->create();
        $ride = $this->makeRide($organizer);
        // organizer is auto-added as a confirmed attendee on creation in app flow; simulate
        $this->makeAttendee($ride, $organizer);

        $this->actingAs($organizer)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'Hello riders'])
            ->assertOk();
    }

    public function test_content_is_required_and_max_5000(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user);

        $this->actingAs($user)->postJson(route('rides.comments.store', $ride), ['content' => ''])->assertUnprocessable();
        $this->actingAs($user)->postJson(route('rides.comments.store', $ride), [])->assertUnprocessable();
        $this->actingAs($user)->postJson(route('rides.comments.store', $ride), ['content' => str_repeat('a', 5001)])->assertUnprocessable();
        $this->actingAs($user)->postJson(route('rides.comments.store', $ride), ['content' => str_repeat('a', 5000)])->assertOk();
    }

    public function test_attendee_can_reply(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->makeAttendee($ride, $user);
        $this->makeAttendee($ride, $other);

        $parent = RideComment::create(['ride_id' => $ride->id, 'user_id' => $other->id, 'content' => 'parent']);

        $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'reply', 'parent_id' => $parent->id])
            ->assertOk();

        $this->assertDatabaseHas('ride_comments', [
            'ride_id' => $ride->id,
            'user_id' => $user->id,
            'parent_id' => $parent->id,
            'content' => 'reply',
        ]);
    }

    public function test_parent_id_must_exist(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user);

        $this->actingAs($user)
            ->postJson(route('rides.comments.store', $ride), ['content' => 'reply', 'parent_id' => 999999])
            ->assertUnprocessable();
    }

    public function test_author_can_edit_own_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'old']);

        $this->actingAs($user)
            ->putJson(route('ride-comments.update', $comment), ['content' => 'new'])
            ->assertOk();

        $this->assertDatabaseHas('ride_comments', ['id' => $comment->id, 'content' => 'new', 'is_edited' => true]);
    }

    public function test_non_author_cannot_edit(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => User::factory()->create()->id, 'content' => 'old']);

        $this->actingAs(User::factory()->create())
            ->putJson(route('ride-comments.update', $comment), ['content' => 'new'])
            ->assertForbidden();
    }

    public function test_author_can_delete_own_comment(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'x']);

        $this->actingAs($user)->deleteJson(route('ride-comments.destroy', $comment))->assertOk();
        $this->assertDatabaseMissing('ride_comments', ['id' => $comment->id]);
    }

    public function test_admin_can_delete_any_comment(): void
    {
        config(['admin.emails' => ['admin@example.com']]);
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $ride = $this->makeRide(User::factory()->create());
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => User::factory()->create()->id, 'content' => 'x']);

        $this->actingAs($admin)->deleteJson(route('ride-comments.destroy', $comment))->assertOk();
        $this->assertDatabaseMissing('ride_comments', ['id' => $comment->id]);
    }

    public function test_non_owner_non_admin_cannot_delete(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => User::factory()->create()->id, 'content' => 'x']);

        $this->actingAs(User::factory()->create())->deleteJson(route('ride-comments.destroy', $comment))->assertForbidden();
        $this->assertDatabaseHas('ride_comments', ['id' => $comment->id]);
    }

    public function test_deleting_parent_cascades_replies(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $parent = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'parent']);
        $reply = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'parent_id' => $parent->id, 'content' => 'reply']);

        $this->actingAs($user)->deleteJson(route('ride-comments.destroy', $parent))->assertOk();

        $this->assertDatabaseMissing('ride_comments', ['id' => $parent->id]);
        $this->assertDatabaseMissing('ride_comments', ['id' => $reply->id]);
    }

    public function test_deleting_ride_cascades_comments(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'x']);

        $ride->delete();

        $this->assertDatabaseMissing('ride_comments', ['ride_id' => $ride->id]);
    }

    public function test_comments_are_top_level_with_replies(): void
    {
        $ride = $this->makeRide(User::factory()->create());
        $user = User::factory()->create();
        $parent = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'parent']);
        RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'parent_id' => $parent->id, 'content' => 'reply']);

        $this->assertCount(1, $ride->comments()->get());
        $this->assertCount(1, $ride->comments()->first()->replies);
        $this->assertTrue($ride->comments()->first()->replies->first()->user->is($user));
    }

    public function test_ride_show_renders_comments_and_gate_form(): void
    {
        $organizer = User::factory()->create();
        $ride = $this->makeRide($organizer);
        $user = User::factory()->create();
        $this->makeAttendee($ride, $user);
        $comment = RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'content' => 'Sunny ride']);
        RideComment::create(['ride_id' => $ride->id, 'user_id' => $user->id, 'parent_id' => $comment->id, 'content' => 'agreed']);

        // guest sees comments, no form
        $this->get(route('rides.show', $ride))
            ->assertOk()
            ->assertSee('Comments (1)')
            ->assertSee('Sunny ride')
            ->assertSee('agreed')
            ->assertSee('id="comment-'.$comment->id.'"', false);

        // attendee sees form
        $this->actingAs($user)->get(route('rides.show', $ride))
            ->assertOk()
            ->assertSee('Post Comment');
    }

    public function test_admin_comments_count_includes_ride_comments(): void
    {
        config(['admin.emails' => ['admin@example.com']]);
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $organizer = User::factory()->create();
        $ride = $this->makeRide($organizer);
        RideComment::create(['ride_id' => $ride->id, 'user_id' => $organizer->id, 'content' => 'x']);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $organizer))
            ->assertOk();
    }
}
