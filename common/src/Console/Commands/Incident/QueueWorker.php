<?php

declare(strict_types=1);

namespace FansApi\Common\Console\Commands\Incident;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ClearableQueue;
use Illuminate\Queue\QueueManager;
use Symfony\Component\Process\Process;

class QueueWorker
{
    public function __construct(
        private QueueManager $queueManager,
        private Repository $config,
    ) {
    }

    public function clear(string $queue): void
    {
        $connection = $this->queueManager->connection('redis');
        $connection instanceof ClearableQueue && $connection->clear($queue);
    }

    public function start(string $queue, string ...$options): Process
    {
        $process = new Process(
            [PHP_BINARY, 'artisan', 'queue:work', 'redis', "--queue={$queue}", '--timeout=60', '--tries=1', '--sleep=1', ...$options],
            base_path(),
            ['ONLYFANS_BASE_URL' => $this->config->get('common.services.onlyfans.fake_base_url')],
            timeout: null,
        );
        $process->disableOutput();
        $process->start();

        return $process;
    }
}
