<?php

declare(strict_types=1);

namespace FansApi\Common\Exceptions;

use FansApi\Common\Enums\RefreshOutcome;
use RuntimeException;

class RefreshFailedException extends RuntimeException
{
    public function __construct(
        private RefreshOutcome $outcome,
        string $message,
        private ?int $status = null,
        private ?string $responseSample = null,
    ) {
        parent::__construct($message);
    }

    public function getOutcome(): RefreshOutcome
    {
        return $this->outcome;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function getResponseSample(): ?string
    {
        return $this->responseSample;
    }
}
