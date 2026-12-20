<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;

class InvalidResponseException extends OnlyFansApiException
{
    private const SAMPLE_BYTES = 2048;

    public function __construct(string $message, int $status, string $body)
    {
        parent::__construct(RefreshOutcome::InvalidResponse, $message, $status, substr($body, 0, self::SAMPLE_BYTES));
    }
}
