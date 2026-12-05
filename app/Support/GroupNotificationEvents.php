<?php

namespace App\Support;

final class GroupNotificationEvents
{
    public const RIDE_CREATED = 'ride_created';

    public const RIDE_JOINED = 'ride_joined';

    public const RIDE_CHANGED = 'ride_changed';

    public const RIDE_CANCELLED = 'ride_cancelled';

    public const RIDE_REMINDER = 'ride_reminder';

    public const ROUTE_COMMENTS = 'route_comments';

    public const RIDE_COMMENTS = 'ride_comments';

    public const OPEN_RIDES = 'open_rides';

    public const COMMENTS = self::ROUTE_COMMENTS;

    public static function all(): array
    {
        return [
            self::RIDE_CREATED,
            self::RIDE_JOINED,
            self::RIDE_CHANGED,
            self::RIDE_CANCELLED,
            self::RIDE_REMINDER,
            self::ROUTE_COMMENTS,
            self::RIDE_COMMENTS,
            self::OPEN_RIDES,
        ];
    }

    public static function labels(): array
    {
        return [
            self::RIDE_CREATED => 'Ride created',
            self::RIDE_JOINED => 'Ride joins',
            self::RIDE_CHANGED => 'Ride changes',
            self::RIDE_CANCELLED => 'Ride cancellation',
            self::RIDE_REMINDER => 'Ride reminders',
            self::ROUTE_COMMENTS => 'Route comments',
            self::RIDE_COMMENTS => 'Ride comments',
            self::OPEN_RIDES => 'Open rides',
        ];
    }
}
