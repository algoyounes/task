<?php

declare(strict_types=1);

namespace FansApi\Common\Enums;

enum RefreshOutcome: string
{
    case Succeeded = 'succeeded';
    case Stale = 'stale';
    case RateLimited = 'rate_limited';
    case TemporaryError = 'temporary_error';
    case InvalidResponse = 'invalid_response';
    case SignatureRejected = 'signature_rejected';
    case PermanentError = 'permanent_error';

    public function isTemporaryFailure(): bool
    {
        return $this === self::RateLimited || $this === self::TemporaryError;
    }

    public function isPermanentFailure(): bool
    {
        return $this === self::InvalidResponse || $this === self::SignatureRejected || $this === self::PermanentError;
    }
}
