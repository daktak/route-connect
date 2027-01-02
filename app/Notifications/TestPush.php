<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasEmailNotification;
use App\Notifications\Concerns\HasPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TestPush extends Notification
{
    public const PUSH_CATEGORY = 'ride_invitations';

    use HasEmailNotification, HasPushNotification, Queueable;

    public function via(object $notifiable): array
    {
        return $this->pushChannels($notifiable);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'test_push',
            'title' => 'Test push notification',
            'message' => 'This is a test push notification.',
            'url' => url('/'),
        ];
    }
}
