<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Notification Retention
    |--------------------------------------------------------------------------
    |
    | How many days read notifications are kept before the scheduled
    | notifications:prune command deletes them. Unread notifications are
    | never pruned automatically.
    |
    */

    'retention_days' => max(1, (int) env('NOTIFICATION_RETENTION_DAYS', 90)),

    'email_enabled' => (bool) env('EMAIL_NOTIFICATIONS_ENABLED', false),

    'push_enabled' => (bool) env('PUSH_NOTIFICATIONS_ENABLED', false),

    'email_categories' => [
        'route_comments' => 'Comments on my routes',
        'ride_comments' => 'Comments on my rides',
        'ride_joined' => 'People joining my rides',
        'ride_left' => 'People leaving my rides',
        'ride_changed' => 'Ride changes',
        'ride_cancelled' => 'Ride cancellations',
        'ride_reminders' => 'Ride reminders',
        'group_invitations' => 'Group invitations',
        'ride_invitations' => 'Ride invitations',
        'group_join_requests' => 'Group join requests',
        'group_join_request_updates' => 'Updates to my join requests',
    ],

    'email_defaults' => [
        'ride_changed' => true,
        'ride_cancelled' => true,
        'group_invitations' => true,
        'ride_invitations' => true,
        'group_join_requests' => true,
    ],

    'push_defaults' => [
        'route_comments' => true,
        'ride_comments' => true,
        'ride_joined' => true,
        'ride_left' => true,
        'ride_changed' => true,
        'ride_cancelled' => true,
        'ride_reminders' => true,
        'group_invitations' => true,
        'ride_invitations' => true,
        'group_join_requests' => true,
        'group_join_request_updates' => true,
    ],

    'email_digest' => [
        'daily_hour' => (int) env('EMAIL_DIGEST_DAILY_HOUR', 4),
        'weekly_day' => env('EMAIL_DIGEST_WEEKLY_DAY', 'friday'),
        'weekly_hour' => (int) env('EMAIL_DIGEST_WEEKLY_HOUR', 4),
        'timezone' => env('EMAIL_DIGEST_TIMEZONE') ?: env('APP_DEFAULT_TIMEZONE', 'UTC'),
    ],

    'global' => [
        'ride_created' => (bool) env('NOTIFY_OPEN_RIDE_CREATED', true),
        'ride_joined' => (bool) env('NOTIFY_OPEN_RIDE_JOINED', true),
        'ride_left' => (bool) env('NOTIFY_OPEN_RIDE_LEFT', true),
        'ride_changed' => (bool) env('NOTIFY_OPEN_RIDE_CHANGED', true),
        'ride_cancelled' => (bool) env('NOTIFY_OPEN_RIDE_CANCELLED', true),
        'ride_reminder' => (bool) env('NOTIFY_OPEN_RIDE_REMINDER', true),
        'route_comments' => (bool) env('NOTIFY_OPEN_ROUTE_COMMENTS', env('NOTIFY_OPEN_COMMENTS', true)),
        'ride_comments' => (bool) env('NOTIFY_OPEN_RIDE_COMMENTS', true),
    ],

];
