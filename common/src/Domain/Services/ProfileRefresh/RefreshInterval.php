<?php

declare(strict_types=1);

namespace FansApi\Common\Domain\Services\ProfileRefresh;

use Carbon\CarbonImmutable;
use FansApi\Common\Enums\RefreshOutcome;

class RefreshInterval
{
    private const POPULAR_LIKES = 100000;
    private const POPULAR_HOURS = 24;
    private const DEFAULT_HOURS = 72;
    private const TEMPORARY_FAILURE_MINUTES = 15;

    public function afterSuccess(int $likes, CarbonImmutable $now): CarbonImmutable
    {
        return $now->addHours($likes > self::POPULAR_LIKES ? self::POPULAR_HOURS : self::DEFAULT_HOURS);
    }

    public function afterFailure(RefreshOutcome $outcome, ?int $likes, CarbonImmutable $now): CarbonImmutable
    {
        return match (true) {
            $outcome->isTemporaryFailure() => $now->addMinutes(self::TEMPORARY_FAILURE_MINUTES),
            $likes === null => $now->addHours(self::DEFAULT_HOURS),
            default => $this->afterSuccess($likes, $now),
        };
    }
}
