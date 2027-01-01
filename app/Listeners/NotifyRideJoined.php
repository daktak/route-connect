<?php

namespace App\Listeners;

use App\Events\RideJoined;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Notifications\RideJoined as RideJoinedNotification;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideJoined
{
    use BuildsDiscordMessages;

    public function handle(RideJoined $event): void
    {
        $ride = $event->ride;
        if ($ride->isCompleted()) {
            return;
        }

        $ride->loadMissing('route', 'organizer');

        if ($ride->organizer_id !== $event->attendee->id && $ride->organizer) {
            $ride->organizer->notify(new RideJoinedNotification($ride, $event->attendee));
        }

        $message = "{$event->attendee->name} has joined ride {$this->link($this->rideName($ride), route('rides.show', $ride))}.";

        if ($ride->isOpenEvent()) {
            $this->sendToGlobal($message, 'ride_joined');
        }

        if ($ride->group) {
            app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_JOINED, $message, $message, $ride->isOpenEvent());
        }
    }
}
