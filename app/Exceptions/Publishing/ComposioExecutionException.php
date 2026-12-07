<?php

namespace App\Exceptions\Publishing;

use RuntimeException;

class ComposioExecutionException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $toolSlug = null,
        public readonly ?string $logId = null,
        public readonly int $statusCode = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
