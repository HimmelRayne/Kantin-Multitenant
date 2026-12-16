<?php

namespace App\Contracts;

use App\Models\PushSubscription;
use App\Push\PushResult;

interface PushSender
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(PushSubscription $subscription, array $payload): PushResult;
}
