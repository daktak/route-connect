<?php

namespace App\Listeners;

use App\Events\RideCreated;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideCreated
{
    use BuildsDiscordMessages;

    public function handle(RideCreated $event): void
    {
        $ride = $event->ride;
        if ($ride->isCompleted()) {
            return;
        }

        $ride->loadMissing('route');

        $routeName = $ride->route?->name ?: $this->rideName($ride);
        $routeUrl = $ride->route
            ? route('routes.show', $ride->route)
            : route('rides.show', $ride);
        $meetingName = $ride->meeting_point_name;
        $mapUrl = $ride->meetingPointMapUrl();
        $meeting = $meetingName && $mapUrl
            ? $this->link($meetingName, $mapUrl)
            : ($meetingName ?: 'TBA');

        if ($ride->isOpenEvent()) {
            $message = "{$event->creator->name} has created a ride "
                .$this->link($this->rideName($ride), route('rides.show', $ride))
                ." using route {$this->link($routeName, $routeUrl)}"
                ." leaving from {$meeting} at {$this->rideWhen($ride)}.";

            $this->sendToGlobal($message, 'ride_created');

            if ($ride->group) {
                app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_CREATED, $message, $message, true);
            }
        } elseif ($ride->group_id !== null) {
            $groupMessage = "{$event->creator->name} has created a ride ".$this->link($this->rideName($ride), route('rides.show', $ride)).' in '.$ride->group?->name.'.';

            if ($ride->group) {
                app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_CREATED, $groupMessage, $groupMessage, false);
            }
        }
    }
}
