<?php

namespace App\Listeners;

use App\Events\RideCancelled;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Notifications\RideCancelled as RideCancelledNotification;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideCancelled
{
    use BuildsDiscordMessages;

    public function handle(RideCancelled $event): void
    {
        $ride = $event->ride;
        if ($ride->isCompleted()) {
            return;
        }

        $ride->loadMissing('route');

        foreach ($event->attendees as $attendee) {
            $attendee->user?->notify(new RideCancelledNotification($ride, $event->message));
        }

        $message = "Ride {$this->rideName($ride)} scheduled for {$this->rideWhen($ride)} has been cancelled.";

        if ($ride->isOpenEvent()) {
            $this->sendToGlobal($message, 'ride_cancelled');
        }

        if ($ride->group) {
            app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_CANCELLED, $message, $message, $ride->isOpenEvent());
        }
    }
}
