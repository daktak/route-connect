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
