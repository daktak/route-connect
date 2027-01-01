<?php

namespace App\Listeners;

use App\Events\RideReminder;
use App\Listeners\Concerns\BuildsDiscordMessages;
use App\Notifications\RideReminder as RideReminderNotification;
use App\Services\GroupNotificationService;
use App\Support\GroupNotificationEvents;

class NotifyRideReminder
{
    use BuildsDiscordMessages;

    public function handle(RideReminder $event): void
    {
        if ($event->ride->isCompleted()) {
            return;
        }

        foreach ($event->users as $user) {
            $user->notify(new RideReminderNotification($event->ride));
        }

        $message = "Reminder: ride {$this->link($this->rideName($event->ride), route('rides.show', $event->ride))} starts at {$this->rideWhen($event->ride)}.";

        if ($event->ride->isOpenEvent()) {
            $this->sendToGlobal($message, 'ride_reminder');
        }

        if ($event->ride->group) {
            app(GroupNotificationService::class)->send($event->ride->group, GroupNotificationEvents::RIDE_REMINDER, $message, $message, $event->ride->isOpenEvent());
        }
    }
}
