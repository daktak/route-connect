<?php

namespace App\Notifications\Concerns;

use App\Models\User;
use App\Services\PushNotificationService;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

trait HasPushNotification
{
    public function pushChannels(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User
            && app(PushNotificationService::class)->shouldSend($notifiable, $this)) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        $data = $this->toArray($notifiable);

        $message = (new WebPushMessage)
            ->title($data['title'] ?? config('app.name'))
            ->body($data['message'] ?? '')
            ->icon(url('/icons/icon-192.png'))
            ->badge(url('/icons/favicon-32x32.png'))
            ->data([
                'url' => $data['url'] ?? url('/'),
                'type' => $data['type'] ?? static::class,
            ]);

        $message->tag($this->pushTag($data));

        return $message;
    }

    protected function pushTag(array $data): string
    {
        $type = $data['type'] ?? class_basename(static::class);

        foreach (['comment_id', 'invitation_id', 'ride_id', 'route_id'] as $key) {
            if (! empty($data[$key])) {
                return strtolower((string) $type).'-'.$key.'-'.$data[$key];
            }
        }

        return strtolower((string) $type);
    }
}
