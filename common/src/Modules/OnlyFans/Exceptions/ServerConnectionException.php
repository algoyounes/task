<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;

class ServerConnectionException extends OnlyFansApiException
{
    public function __construct(string $message)
    {
        parent::__construct(RefreshOutcome::TemporaryError, $message);
    }
}
