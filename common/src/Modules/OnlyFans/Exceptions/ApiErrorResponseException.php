<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;

class ApiErrorResponseException extends OnlyFansApiException
{
    public function __construct(int $status, ?string $message)
    {
        parent::__construct(RefreshOutcome::PermanentError, $message ?? 'Upstream client error', $status);
    }
}
