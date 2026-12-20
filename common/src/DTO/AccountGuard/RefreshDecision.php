<?php

declare(strict_types=1);

namespace FansApi\Common\DTO\AccountGuard;

use FansApi\Common\Enums\RefreshAction;
use FansApi\Common\Exceptions\RefreshFailedException;

class RefreshDecision
{
    public function __construct(
        private RefreshAction $action,
        private int $delay = 0,
        private ?RefreshFailedException $failure = null,
    ) {
    }

    public function getAction(): RefreshAction
    {
        return $this->action;
    }

    public function getDelay(): int
    {
        return $this->delay;
    }

    public function getFailure(): ?RefreshFailedException
    {
        return $this->failure;
    }
}
