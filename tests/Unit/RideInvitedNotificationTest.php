<?php

namespace Tests\Unit;

use App\Models\GroupRide;
use App\Models\RideInvitation;
use App\Models\Route;
use App\Models\User;
use App\Notifications\RideInvited;
use Tests\TestCase;

class RideInvitedNotificationTest extends TestCase
{
    public function test_it_includes_ride_and_route_names(): void
    {
        $route = new Route(['name' => 'Sunday Loop']);
        $route->id = 5;

        $ride = new GroupRide(['title' => 'Morning Spin']);
        $ride->id = 10;
        $ride->setRelation('route', $route);

        $invitation = new RideInvitation;
        $invitation->id = 3;

        $data = (new RideInvited($ride, $invitation))->toArray(new User);

        $this->assertSame('Morning Spin', $data['ride_name']);
        $this->assertSame('Sunday Loop', $data['route_name']);
        $this->assertStringContainsString('Morning Spin', $data['message']);
        $this->assertStringContainsString('Sunday Loop', $data['message']);
    }

    public function test_it_falls_back_to_route_name_for_the_ride(): void
    {
        $route = new Route(['name' => 'Sunday Loop']);
        $route->id = 5;

        $ride = new GroupRide;
        $ride->id = 10;
        $ride->setRelation('route', $route);

        $invitation = new RideInvitation;
        $invitation->id = 3;

        $data = (new RideInvited($ride, $invitation))->toArray(new User);

        $this->assertSame('Sunday Loop', $data['ride_name']);
        $this->assertStringContainsString('Sunday Loop', $data['message']);
    }
}
