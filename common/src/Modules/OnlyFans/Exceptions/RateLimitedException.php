<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;

class RateLimitedException extends OnlyFansApiException
{
    public function __construct(int $status)
    {
        parent::__construct(RefreshOutcome::RateLimited, 'Rate limited', $status);
    }
}
