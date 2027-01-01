<?php

namespace App\Listeners;

use App\Events\RideChanged;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Notifications\RideChanged as RideChangedNotification;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideChanged
{
    use BuildsDiscordMessages;

    public function handle(RideChanged $event): void
    {
        $ride = $event->ride;
        if ($ride->isCompleted()) {
            return;
        }

        $ride->loadMissing('route');

        foreach ($event->attendees as $attendee) {
            $attendee->user?->notify(new RideChangedNotification($ride, $event->message));
        }

        $message = "{$event->actor->name} updated ride {$this->link($this->rideName($ride), route('rides.show', $ride))} — the route or date changed; attendees must reconfirm.";

        if ($ride->isOpenEvent()) {
            $this->sendToGlobal($message, 'ride_changed');
        }

        if ($ride->group) {
            app(GroupNotificationService::class)->send($ride->group, GroupNotificationEvents::RIDE_CHANGED, $message, $message, $ride->isOpenEvent());
        }
    }
}
