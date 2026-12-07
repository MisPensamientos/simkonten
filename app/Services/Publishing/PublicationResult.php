<?php

namespace App\Services\Publishing;

use Carbon\Carbon;

class PublicationResult
{
    public function __construct(
        public readonly string $externalContainerId,
        public readonly string $externalPostId,
        public readonly ?string $publicationUrl = null,
        public readonly ?Carbon $publishedAt = null,
        public readonly string $publishedVia = 'composio'
    ) {}
}
