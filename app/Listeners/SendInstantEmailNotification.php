<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\EmailNotificationService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;

class SendInstantEmailNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database'
            || ! $event->notifiable instanceof User
            || ! $event->response instanceof DatabaseNotification) {
            return;
        }

        app(EmailNotificationService::class)->sendInstant(
            $event->notifiable,
            $event->notification,
            $event->response
        );
    }
}
