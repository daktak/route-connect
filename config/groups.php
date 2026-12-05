<?php

return [
    'enabled' => (bool) env('GROUPS_ENABLED', true),
    'anyone_can_create' => (bool) env('ANYONE_CAN_CREATE_GROUPS', true),
    'matrix_notifications' => (bool) env('GROUP_MATRIX_NOTIFICATIONS_ENABLED', true),
];
