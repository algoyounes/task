<?php

declare(strict_types=1);

namespace FansApi\Common\Jobs;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

abstract class BaseJob implements ShouldQueue
{
    use Queueable;

    protected const RETRY_WINDOW_MINUTES = 10;

    public int $tries = 0;
    public int $maxExceptions = 3;
    public int $timeout = 30;

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(static::RETRY_WINDOW_MINUTES);
    }

    public function backoff(): array
    {
        return [5, 15, 45];
    }
}
