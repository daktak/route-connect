<?php

namespace App\Console\Commands;

use App\Mail\NotificationDigest;
use App\Models\EmailDigestLog;
use App\Models\User;
use App\Services\EmailNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendEmailDigests extends Command
{
    protected $signature = 'notifications:send-email-digests';

    protected $description = 'Send queued email digests for users';

    public function handle(EmailNotificationService $emailNotifications): int
    {
        if (! $emailNotifications->available()) {
            return self::SUCCESS;
        }

        $notifications = DB::table('notifications')
            ->whereNull('read_at')
            ->whereNull('emailed_at')
            ->where('notifiable_type', (new User)->getMorphClass())
            ->orderBy('created_at')
            ->get();

        $byUser = $notifications->groupBy('notifiable_id');

        foreach ($byUser as $userId => $rows) {
            $user = User::find($userId);

            if (! $user || ! $emailNotifications->digestDue($user)) {
                continue;
            }

            $groups = [];
            $notificationIds = [];

            foreach ($rows as $row) {
                $category = $emailNotifications->categoryFor($row->type);

                if (! $category || ! $user->wantsEmailCategory($category)) {
                    continue;
                }

                $data = json_decode((string) $row->data, true) ?: [];
                $groups[$category]['label'] = config("notifications.email_categories.{$category}", $category);
                $groups[$category]['items'][] = [
                    'title' => $data['title'] ?? null,
                    'message' => $data['message'] ?? null,
                    'url' => $data['url'] ?? null,
                ];
                $notificationIds[] = $row->id;
            }

            if ($groups === []) {
                continue;
            }

            $period = $emailNotifications->digestPeriod($user);

            if ($period === null) {
                continue;
            }

            Mail::to($user)->queue(new NotificationDigest($user, array_values($groups), $user->emailDigestFrequency()));

            DB::table('notifications')->whereIn('id', $notificationIds)->update(['emailed_at' => now()]);

            EmailDigestLog::create([
                'user_id' => $user->id,
                'period_start' => $period[0],
                'period_end' => $period[1],
                'notification_count' => count($notificationIds),
                'sent_at' => now(),
            ]);
        }

        return self::SUCCESS;
    }
}
