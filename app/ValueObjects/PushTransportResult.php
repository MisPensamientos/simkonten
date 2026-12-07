<?php

namespace App\ValueObjects;

final readonly class PushTransportResult
{
    public function __construct(
        public bool $successful,
        public ?int $statusCode = null,
    ) {}

    public function isPermanentFailure(): bool
    {
        return in_array($this->statusCode, [404, 410], true);
    }
}
