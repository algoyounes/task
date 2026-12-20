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
use Illuminate\Queue\QueueManager;
use Illuminate\Redis\RedisManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Tests\FakeServices\OnlyFans\ScriptStep;
use Tests\FakeServices\OnlyFans\ScriptStore;

#[AsCommand(name: 'workload:run')]
class WorkloadRunCommand extends Command
{
    public const BUSY_ACCOUNT = 'busy-account';
    public const STEADY_ACCOUNT = 'steady-account';
    public const STALE_LIKES = 120000;
    public const LATEST_LIKES = 121000;
    public const LAST_RUN_KEY = 'workload:last-run';
    public const QUEUE_NAME = 'workload_run';

    private const VALID_FIXTURE = 'new-format';
    private const VALID_DELAY_MS = 50;
    private const POLL_MICROSECONDS = 200000;

    protected $signature = 'workload:run
        {--busy-profiles=10 : Profiles on the busy account}
        {--busy-jobs=3 : Jobs pushed for each busy profile}
        {--rate-limited=20 : 429 responses the busy account gets before the limit clears}
        {--steady-profiles=3 : Profiles on the steady account}
        {--delay=300 : Delay of each 429 response in milliseconds}
        {--timeout=300 : Seconds to wait for the queue to drain}';

    protected $description = 'Push a burst for a rate-limited account and a steady account, then report the results';

    private int $busyProfiles = 10;
    private int $busyJobs = 3;
    private int $rateLimited = 20;
    private int $steadyProfiles = 3;
    private int $delay = 300;
    private int $timeout = 300;

    public function __construct(
        private AccountService $accountService,
        private ProfileService $profileService,
        private RefreshAttemptService $refreshAttemptService,
        private JobDispatcherService $jobDispatcherService,
        private QueueManager $queue,
        private RedisManager $redis,
        private LoggerInterface $logger,
        private QueueWorker $queueWorker,
        private ScriptStore $scriptStore,
    ) {
        parent::__construct();
    }

    private function setOptions(): void
    {
        $this->busyProfiles = (int) $this->option('busy-profiles');
        $this->busyJobs = (int) $this->option('busy-jobs');
        $this->rateLimited = (int) $this->option('rate-limited');
        $this->steadyProfiles = (int) $this->option('steady-profiles');
        $this->delay = (int) $this->option('delay');
        $this->timeout = (int) $this->option('timeout');
    }

    public function handle(): int
    {
        $this->setOptions();
        $this->logger->info('command started', [
            'command' => $this->getName(),
            'busy_profiles' => $this->busyProfiles,
            'busy_jobs' => $this->busyJobs,
            'rate_limited' => $this->rateLimited,
            'steady_profiles' => $this->steadyProfiles,
        ]);
        $this->deletePreviousRun();

        $busyUsernames = $this->usernames(self::BUSY_ACCOUNT, $this->busyProfiles);
        $steadyUsernames = $this->usernames(self::STEADY_ACCOUNT, $this->steadyProfiles);
        $busyAccount = $this->createAccount(self::BUSY_ACCOUNT, $busyUsernames, $this->busyResponses());
        $steadyAccount = $this->createAccount(self::STEADY_ACCOUNT, $steadyUsernames, [$this->validResponse()]);

        $this->queueWorker->clear(self::QUEUE_NAME);
        $startedAt = CarbonImmutable::now();
        $jobCounts = [
            self::BUSY_ACCOUNT => $this->pushJobs($busyAccount, $busyUsernames, $this->busyJobs),
            self::STEADY_ACCOUNT => $this->pushJobs($steadyAccount, $steadyUsernames, 1),
        ];
        [$queueSize, $maxOldestWait] = $this->waitForQueue();

        $this->saveRun([
            'started_at' => $startedAt->toDateTimeString(),
            'duration_s' => round($startedAt->diffInSeconds(CarbonImmutable::now()), 1),
            'options' => $this->options(),
            'jobs' => $jobCounts,
            'accounts' => [self::BUSY_ACCOUNT => $busyAccount->getId(), self::STEADY_ACCOUNT => $steadyAccount->getId()],
            'max_oldest_wait_s' => $maxOldestWait,
            'left_in_queue' => $queueSize,
        ]);

        $this->newLine();
        $this->call('workload:report');

        return $queueSize === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{int, int}
     */
    private function waitForQueue(): array
    {
        $maxOldestWait = 0;
        $deadline = time() + $this->timeout;

        while (($queueSize = $this->queueSize()) > 0 && time() < $deadline) {
            $maxOldestWait = max($maxOldestWait, $this->oldestWait());
            $this->output->write("\rqueue {$queueSize}  oldest wait {$maxOldestWait}s   ");
            usleep(self::POLL_MICROSECONDS);
        }

        return [$queueSize, $maxOldestWait];
    }

    private function saveRun(array $run): void
    {
        $this->redis->connection()->set(self::LAST_RUN_KEY, json_encode($run));

        $context = ['command' => $this->getName(), 'max_oldest_wait_s' => $run['max_oldest_wait_s'], 'left_in_queue' => $run['left_in_queue']];
        $run['left_in_queue'] === 0
            ? $this->logger->info('command ended', $context)
            : $this->logger->error('command failed, queue not drained', $context);
    }

    /**
     * @return list<ScriptStep>
     */
    private function busyResponses(): array
    {
        return [...array_fill(0, $this->rateLimited, new ScriptStep(status: 429, delayMs: $this->delay)), $this->validResponse()];
    }

    private function deletePreviousRun(): void
    {
        $lastRun = json_decode((string) $this->redis->connection()->get(self::LAST_RUN_KEY), true) ?? [];

        foreach ($lastRun['accounts'] ?? [] as $accountId) {
            $this->refreshAttemptService->deleteByAccountId($accountId);
            $this->profileService->deleteByAccountId($accountId);
        }
    }

    private function validResponse(): ScriptStep
    {
        return new ScriptStep(fixture: self::VALID_FIXTURE, delayMs: self::VALID_DELAY_MS);
    }

    /**
     * @param  list<string>  $usernames
     * @param  list<ScriptStep>  $responses
     */
    private function createAccount(string $accountName, array $usernames, array $responses): Account
    {
        $now = CarbonImmutable::now();
        $account = $this->accountService->createWithRandomBrowserId($accountName.' '.$now->format('Y-m-d H:i:s.u'));

        $this->scriptStore->reset($account->getBrowserId(), $usernames);
        $this->scriptStore->set($account->getBrowserId(), $responses);

        foreach ($usernames as $username) {
            $this->profileService->create([
                Profile::ACCOUNT_ID_COLUMN => $account->getId(),
                Profile::USERNAME_COLUMN => $username,
                Profile::LIKES_COLUMN => self::STALE_LIKES,
                Profile::LAST_REFRESHED_AT_COLUMN => $now->subDays(3),
                Profile::NEXT_REFRESH_AT_COLUMN => $now->addDay(),
            ]);
        }

        return $account;
    }

    /**
     * @param  list<string>  $usernames
     * @return array{pushed: int, queued: int}
     */
    private function pushJobs(Account $account, array $usernames, int $jobsPerProfile): array
    {
        $queued = 0;

        for ($round = 0; $round < $jobsPerProfile; $round++) {
            foreach ($usernames as $username) {
                $queued += (int) $this->jobDispatcherService->dispatch((new RefreshProfileJob($account->getId(), $username))->onQueue(self::QUEUE_NAME));
            }
        }

        return ['pushed' => count($usernames) * $jobsPerProfile, 'queued' => $queued];
    }

    /**
     * @return list<string>
     */
    private function usernames(string $accountName, int $count): array
    {
        return array_map(fn (int $number) => str_replace('-account', '', $accountName).'-creator-'.$number, range(1, $count));
    }

    private function queueSize(): int
    {
        return $this->queue->connection('redis')->size(self::QUEUE_NAME);
    }

    private function oldestWait(): int
    {
        $connection = $this->redis->connection();
        $pushedAt = array_map(
            fn (string $payload) => json_decode($payload, true)['createdAt'] ?? time(),
            [
                ...$connection->lrange('queues:'.self::QUEUE_NAME, 0, -1),
                ...$connection->zrange('queues:'.self::QUEUE_NAME.':delayed', 0, -1),
            ],
        );

        return $pushedAt === [] ? 0 : time() - min($pushedAt);
    }
}
