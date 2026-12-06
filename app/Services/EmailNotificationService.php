<?php

namespace App\Services;

use App\Mail\InstantNotificationEmail;
use App\Models\EmailDigestLog;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class EmailNotificationService
{
    public function available(): bool
    {
        return config('notifications.email_enabled', false) && $this->mailConfigured();
    }

    public function mailConfigured(): bool
    {
        $mailer = (string) config('mail.default');

        if ($mailer === '' || in_array($mailer, ['log', 'array', 'null'], true)) {
            return false;
        }

        if (trim((string) config('mail.from.address')) === '') {
            return false;
        }

        if ($mailer === 'smtp' && trim((string) config('mail.mailers.smtp.host')) === '') {
            return false;
        }

        return true;
    }

    public function categoryFor(Notification|string $notification): ?string
    {
        $class = $notification instanceof Notification ? $notification::class : $notification;

        if ($notification instanceof Notification && method_exists($notification, 'emailCategory')) {
            return $notification->emailCategory();
        }

        return defined($class.'::EMAIL_CATEGORY') ? constant($class.'::EMAIL_CATEGORY') : null;
    }

    public function shouldSendInstant(User $user, Notification $notification): bool
    {
        $category = $this->categoryFor($notification);

        return $category !== null
            && $this->available()
            && $user->wantsEmailCategory($category);
    }

    public function sendInstant(User $user, Notification $notification, DatabaseNotification $databaseNotification): void
    {
        if ($databaseNotification->emailed_at !== null || ! $this->shouldSendInstant($user, $notification)) {
            return;
        }

        Mail::to($user)->queue(new InstantNotificationEmail($notification, $user));

        $databaseNotification->forceFill(['emailed_at' => now()])->save();
    }

    public function digestFrequency(User $user): ?string
    {
        if (! $this->available() || ! $user->email_notifications) {
            return null;
        }

        $frequency = $user->emailDigestFrequency();

        return $frequency === 'none' ? null : $frequency;
    }

    public function digestDue(User $user, ?Carbon $now = null): bool
    {
        $frequency = $this->digestFrequency($user);

        if ($frequency === null) {
            return false;
        }

        $now = ($now ?? now())->timezone(config('notifications.email_digest.timezone', config('app.timezone')));
        $period = $this->digestPeriod($user, $now);

        if ($period === null) {
            return false;
        }

        [$start, $end] = $period;

        if ($frequency === 'daily' && $now->hour < (int) config('notifications.email_digest.daily_hour', 4)) {
            return false;
        }

        if ($frequency === 'weekly') {
            $weeklyDay = strtolower((string) config('notifications.email_digest.weekly_day', 'friday'));
            if (strtolower($now->format('l')) !== $weeklyDay || $now->hour < (int) config('notifications.email_digest.weekly_hour', 4)) {
                return false;
            }
        }

        return ! EmailDigestLog::where('user_id', $user->id)
            ->where('period_start', $start)
            ->where('period_end', $end)
            ->exists();
    }

    public function digestPeriod(User $user, ?Carbon $now = null): ?array
    {
        $frequency = $this->digestFrequency($user);

        if ($frequency === null) {
            return null;
        }

        $now = ($now ?? now())->timezone(config('notifications.email_digest.timezone', config('app.timezone')));

        return $frequency === 'daily'
            ? [$now->copy()->startOfDay(), $now->copy()->endOfDay()]
            : [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()];
    }
}
