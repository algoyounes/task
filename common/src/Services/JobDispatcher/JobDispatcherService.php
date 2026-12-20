<?php

declare(strict_types=1);

namespace FansApi\Common\Services\JobDispatcher;

use FansApi\Common\Jobs\BaseJob;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class JobDispatcherService
{
    public function __construct(
        private Dispatcher $dispatcher,
        private Repository $cache,
    ) {
    }

    public function dispatch(BaseJob $job, ?int $delay = null): bool
    {
        if ($job instanceof ShouldBeUnique && ! (new UniqueLock($this->cache))->acquire($job)) {
            return false;
        }

        $delay !== null && $job->delay($delay);
        $this->dispatcher->dispatch($job);

        return true;
    }
}
