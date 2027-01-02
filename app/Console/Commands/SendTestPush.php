<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\TestPush;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;

class SendTestPush extends Command
{
    protected $signature = 'notifications:send-test-push {user : User ID or email}';

    protected $description = 'Send a test push notification to a given user';

    public function handle(PushNotificationService $pushNotifications): int
    {
        $userArgument = (string) $this->argument('user');
        $user = $this->resolveUser($userArgument);

        if ($user === null) {
            $this->error('User not found: '.$userArgument);

            return self::FAILURE;
        }

        if (! $pushNotifications->available()) {
            $this->error('Web push is not available. Set notifications.push_enabled=true and configure the VAPID keys.');

            return self::FAILURE;
        }

        $notification = new TestPush;
        $category = $notification::PUSH_CATEGORY;

        if (! $pushNotifications->shouldSend($user, $notification)) {
            $this->warn('Push not enabled for category '.$category.'.');
        }

        $subscriptionCount = $user->pushSubscriptions()->count();

        if ($subscriptionCount === 0) {
            $this->warn('User has no push subscriptions.');
        }

        $user->notify($notification);

        $this->info('Test push notification sent to '.$user->email.'.');
        $this->info('Push subscription(s): '.$subscriptionCount.'.');

        return self::SUCCESS;
    }

    protected function resolveUser(string $value): ?User
    {
        if (ctype_digit($value)) {
            return User::find($value);
        }

        return User::query()->where('email', $value)->first();
    }
}
