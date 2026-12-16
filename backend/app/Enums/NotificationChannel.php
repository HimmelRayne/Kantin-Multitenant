<?php

namespace App\Enums;

enum NotificationChannel: string
{
    case WEBSOCKET = 'WEBSOCKET';
    case WEB_PUSH = 'WEB_PUSH';
}
