<?php

namespace App\Contracts;

use App\Models\PushSubscription;
use App\ValueObjects\PushTransportResult;

interface PushTransport
{
    public function send(PushSubscription $subscription, string $payload): PushTransportResult;
}
