<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;

class SignatureRejectedException extends OnlyFansApiException
{
    public function __construct(int $status)
    {
        parent::__construct(RefreshOutcome::SignatureRejected, 'Signature rejected', $status);
    }
}
