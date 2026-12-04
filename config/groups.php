<?php

return [
    'enabled' => (bool) env('GROUPS_ENABLED', true),
    'anyone_can_create' => (bool) env('ANYONE_CAN_CREATE_GROUPS', true),
];
