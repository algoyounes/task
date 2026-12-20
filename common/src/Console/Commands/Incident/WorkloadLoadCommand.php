<?php

declare(strict_types=1);

namespace FansApi\Common\Console\Commands\Incident;

use Carbon\CarbonImmutable;
use FansApi\Common\Jobs\RefreshProfileJob;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Account\AccountService;
use FansApi\Common\Services\JobDispatcher\JobDispatcherService;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Queue\QueueManager;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Collection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Process;
use Tests\FakeServices\OnlyFans\ScriptStep;
use Tests\FakeServices\OnlyFans\ScriptStore;

#[AsCommand(name: 'workload:load')]
class WorkloadLoadCommand extends Command
{
    public const QUEUE_NAME = 'workload_load';

    private const LAST_RUN_KEY = 'workload:load:last-run';
    private const POLL_MICROSECONDS = 500000;
    private const MYSQL_COUNTERS = ['Com_insert', 'Com_update', 'Com_delete', 'Com_select'];

    protected $signature = 'workload:load
        {--accounts=50 : Accounts}
        {--profiles=40 : Profiles on each account, one job each}
        {--workers=16 : Worker processes}
        {--delay=0 : Delay of each upstream response in milliseconds}
        {--timeout=900 : Seconds to wait for the queue to drain}';

    protected $description = 'Run one job for many profiles on many workers and report throughput and the writes per job';

    private int $accounts = 50;
    private int $profiles = 40;
    private int $workers = 16;
    private int $delay = 0;
    private int $timeout = 900;

    public function __construct(
        private AccountService $accountService,
        private ProfileService $profileService,
        private RefreshAttemptService $refreshAttemptService,
        private JobDispatcherService $jobDispatcherService,
        private QueueManager $queue,
        private RedisManager $redis,
        private ConnectionInterface $database,
        private QueueWorker $queueWorker,
        private ScriptStore $scriptStore,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    private function setOptions(): void
    {
        $this->accounts = (int) $this->option('accounts');
        $this->profiles = (int) $this->option('profiles');
        $this->workers = (int) $this->option('workers');
        $this->delay = (int) $this->option('delay');
        $this->timeout = (int) $this->option('timeout');
    }

    public function handle(): int
    {
        $this->setOptions();
        $this->logger->info('command started', [
            'command' => $this->getName(),
            'accounts' => $this->accounts,
            'profiles' => $this->profiles,
            'workers' => $this->workers,
            'delay' => $this->delay,
        ]);
        $this->deletePreviousRun();
        $this->queueWorker->clear(self::QUEUE_NAME);

        $accounts = $this->createAccounts();
        $jobs = $this->createProfiles($accounts);

        $beforePush = $this->counters();
        $pushSeconds = $this->secondsFor(fn () => $this->pushJobs($jobs));
        $afterPush = $this->counters();
        $runSeconds = $this->secondsFor(fn () => $this->runWorkers());
        $afterRun = $this->counters();

        $outcomes = $this->outcomes($accounts);
        $measures = $this->measures($accounts, count($jobs), $outcomes, $pushSeconds, $runSeconds, $this->delta($beforePush, $afterPush), $this->delta($afterPush, $afterRun));
        $this->table(['Measure', 'Value'], array_map(null, array_keys($measures), $measures));

        return $this->finish($measures, $outcomes->get('succeeded', 0) === count($jobs));
    }

    /**
     * @return Collection<int, Account>
     */
    private function createAccounts(): Collection
    {
        $now = CarbonImmutable::now();
        $accounts = collect(range(1, $this->accounts))->map(function (int $number) use ($now) {
            $account = $this->accountService->createWithRandomBrowserId("load-account-{$number} ".$now->format('Y-m-d H:i:s.u'));
            $this->scriptStore->set($account->getBrowserId(), [new ScriptStep(fixture: 'new-format', delayMs: $this->delay)]);

            return $account;
        });
        $this->redis->connection()->set(self::LAST_RUN_KEY, json_encode($accounts->map->getId()->all()));

        return $accounts;
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @return list<array{int, string}>
     */
    private function createProfiles(Collection $accounts): array
    {
        $now = CarbonImmutable::now();
        $jobs = [];

        foreach (range(1, $this->profiles) as $number) {
            foreach ($accounts as $account) {
                $username = "load-{$account->getId()}-{$number}";
                $jobs[] = [$account->getId(), $username];
                $this->profileService->create([
                    Profile::ACCOUNT_ID_COLUMN => $account->getId(),
                    Profile::USERNAME_COLUMN => $username,
                    Profile::LIKES_COLUMN => WorkloadRunCommand::STALE_LIKES,
                    Profile::LAST_REFRESHED_AT_COLUMN => $now->subDays(3),
                    Profile::NEXT_REFRESH_AT_COLUMN => $now->addDay(),
                ]);
            }
        }

        return $jobs;
    }

    /**
     * @param  list<array{int, string}>  $jobs
     */
    private function pushJobs(array $jobs): void
    {
        foreach ($jobs as [$accountId, $username]) {
            $this->jobDispatcherService->dispatch((new RefreshProfileJob($accountId, $username))->onQueue(self::QUEUE_NAME));
        }
    }

    private function runWorkers(): void
    {
        $workers = collect(range(1, $this->workers))->map(fn () => $this->queueWorker->start(self::QUEUE_NAME, '--stop-when-empty'));
        $deadline = microtime(true) + $this->timeout;

        while ($workers->contains(fn (Process $worker) => $worker->isRunning()) && microtime(true) < $deadline) {
            $this->output->write("\rqueue {$this->queueSize()}   ");
            usleep(self::POLL_MICROSECONDS);
        }

        $workers->each(fn (Process $worker) => $worker->stop(5));
        $this->newLine();
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @return Collection<string, int>
     */
    private function outcomes(Collection $accounts): Collection
    {
        return $accounts
            ->flatMap(fn (Account $account) => $this->refreshAttemptService->countByOutcome($account->getId())->map(fn (int $count, string $outcome) => [$outcome, $count])->values())
            ->groupBy(0)
            ->map(fn (Collection $rows) => $rows->sum(1));
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @param  Collection<string, int>  $outcomes
     * @param  array<string, int>  $pushDelta
     * @param  array<string, int>  $runDelta
     */
    private function measures(Collection $accounts, int $jobs, Collection $outcomes, float $pushSeconds, float $runSeconds, array $pushDelta, array $runDelta): array
    {
        $durations = $this->refreshAttemptService->getDurationsByAccountIds($accounts->map->getId()->all());
        $upstreamRequests = $accounts->sum(fn (Account $account) => array_sum($this->scriptStore->stats($account->getBrowserId())));

        return [
            'Accounts / profiles / jobs' => "{$accounts->count()} / {$jobs} / {$jobs}",
            'Worker processes' => $this->workers,
            'Upstream delay (ms)' => $this->delay,
            'Push time (s) / jobs pushed a second' => sprintf('%.1f / %d', $pushSeconds, $jobs / $pushSeconds),
            'Run time (s)' => round($runSeconds, 1),
            'Jobs a second' => round($jobs / $runSeconds, 1),
            'Jobs a second for each worker' => round($jobs / $runSeconds / $this->workers, 1),
            'Mean job time (ms)' => round($runSeconds * $this->workers / $jobs * 1000),
            'Attempt time p50 / p99 / max (ms)' => implode(' / ', [$this->percentile($durations, 50), $this->percentile($durations, 99), $durations->last()]),
            'Attempts by outcome' => json_encode($outcomes),
            'Upstream requests' => $upstreamRequests,
            'Jobs left in the queue' => $this->queueSize(),
            'MySQL writes per job (push / run)' => sprintf('%.2f / %.2f', $this->writes($pushDelta) / $jobs, $this->writes($runDelta) / $jobs),
            'MySQL reads per job (run)' => round($runDelta['Com_select'] / $jobs, 2),
            'Redis commands per job (push / run)' => sprintf('%.2f / %.2f', $pushDelta['redis'] / $jobs, $runDelta['redis'] / $jobs),
            'Redis commands by the fake upstream and the poll (run, estimate)' => $upstreamRequests * 3 + (int) ($runSeconds * 1000000 / self::POLL_MICROSECONDS),
        ];
    }

    private function finish(array $measures, bool $passed): int
    {
        $context = ['command' => $this->getName(), 'measures' => $measures];

        if (! $passed) {
            $this->logger->error('command failed, jobs did not succeed', $context);

            return self::FAILURE;
        }

        $this->logger->info('command ended', $context);

        return self::SUCCESS;
    }

    private function secondsFor(callable $step): float
    {
        $startedAt = microtime(true);
        $step();

        return microtime(true) - $startedAt;
    }

    private function queueSize(): int
    {
        return $this->queue->connection('redis')->size(self::QUEUE_NAME);
    }

    /**
     * @return array<string, int>
     */
    private function counters(): array
    {
        $mysql = collect($this->database->select("SHOW GLOBAL STATUS WHERE Variable_name IN ('".implode("','", self::MYSQL_COUNTERS)."')"))
            ->mapWithKeys(fn (object $row) => [$row->Variable_name => (int) $row->Value]);

        return [...$mysql->all(), 'redis' => (int) $this->redis->connection()->info('stats')['total_commands_processed']];
    }

    /**
     * @return array<string, int>
     */
    private function delta(array $before, array $after): array
    {
        return array_map(fn (string $key) => $after[$key] - $before[$key], array_combine(array_keys($after), array_keys($after)));
    }

    private function writes(array $delta): int
    {
        return $delta['Com_insert'] + $delta['Com_update'] + $delta['Com_delete'];
    }

    private function percentile(Collection $sorted, int $percent): int
    {
        return $sorted->isEmpty() ? 0 : $sorted->get((int) ceil($percent / 100 * $sorted->count()) - 1);
    }

    private function deletePreviousRun(): void
    {
        foreach (json_decode((string) $this->redis->connection()->get(self::LAST_RUN_KEY), true) ?? [] as $accountId) {
            $this->refreshAttemptService->deleteByAccountId($accountId);
            $this->profileService->deleteByAccountId($accountId);
        }
    }
}
