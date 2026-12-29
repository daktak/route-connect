<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Notifications\Notification;

class PushNotificationService
{
    public function available(): bool
    {
        if (! config('notifications.push_enabled', false)) {
            return false;
        }

        return trim((string) config('webpush.vapid.public_key')) !== ''
            && trim((string) config('webpush.vapid.private_key')) !== ''
            && trim((string) config('webpush.vapid.subject')) !== '';
    }

    public function categoryFor(Notification|string $notification): ?string
    {
        $class = $notification instanceof Notification ? $notification::class : $notification;

        if ($notification instanceof Notification && method_exists($notification, 'pushCategory')) {
            return $notification->pushCategory();
        }

        if (defined($class.'::PUSH_CATEGORY')) {
            return constant($class.'::PUSH_CATEGORY');
        }

        if (defined($class.'::EMAIL_CATEGORY')) {
            return constant($class.'::EMAIL_CATEGORY');
        }

        return null;
    }

    public function shouldSend(User $user, Notification $notification): bool
    {
        $category = $this->categoryFor($notification);

        return $category !== null
            && $this->available()
            && $user->wantsPushCategory($category);
    }
}
