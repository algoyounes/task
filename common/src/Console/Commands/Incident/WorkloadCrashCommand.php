<?php

declare(strict_types=1);

namespace FansApi\Common\Console\Commands\Incident;

use Carbon\CarbonImmutable;
use FansApi\Common\Jobs\RefreshProfileJob;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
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

#[AsCommand(name: 'workload:crash')]
class WorkloadCrashCommand extends Command
{
    public const QUEUE_NAME = 'workload_crash';

    private const LAST_RUN_KEY = 'workload:crash:last-run';
    private const IN_FLIGHT_DELAY_MS = 8000;
    private const POLL_MICROSECONDS = 100000;

    protected $signature = 'workload:crash {--timeout=180 : Seconds to wait for the job to run again}';

    protected $description = 'Kill a worker while it refreshes a profile, then check that the job runs again once';

    private int $timeout = 180;

    public function __construct(
        private AccountService $accountService,
        private ProfileService $profileService,
        private RefreshAttemptService $refreshAttemptService,
        private JobDispatcherService $jobDispatcherService,
        private QueueManager $queue,
        private RedisManager $redis,
        private QueueWorker $queueWorker,
        private ScriptStore $scriptStore,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    private function setOptions(): void
    {
        $this->timeout = (int) $this->option('timeout');
    }

    public function handle(): int
    {
        $this->setOptions();
        $this->logger->info('command started', ['command' => $this->getName(), 'timeout' => $this->timeout]);
        $this->deletePreviousRun();

        $account = $this->createAccount();
        $profile = $this->createProfile($account);
        $this->pushJob($profile);

        $killedAt = $this->killWorkerDuringRequest($account, $profile);
        $ranAgain = $this->startWorkerAndWait($profile);
        $secondsToRecovery = $ranAgain ? round(microtime(true) - $killedAt, 1) : 'timed out';

        return $this->finish($account, $profile, $ranAgain, $secondsToRecovery);
    }

    private function createAccount(): Account
    {
        $account = $this->accountService->createWithRandomBrowserId('crash-account '.CarbonImmutable::now()->format('Y-m-d H:i:s.u'));
        $this->redis->connection()->set(self::LAST_RUN_KEY, $account->getId());

        return $account;
    }

    private function createProfile(Account $account): Profile
    {
        $now = CarbonImmutable::now();
        $username = 'crash-creator-'.$now->getTimestamp();

        $this->scriptStore->reset($account->getBrowserId(), [$username]);
        $this->scriptStore->set($account->getBrowserId(), [
            new ScriptStep(fixture: 'new-format', delayMs: self::IN_FLIGHT_DELAY_MS),
            new ScriptStep(fixture: 'new-format', delayMs: 50),
        ]);

        return $this->profileService->create([
            Profile::ACCOUNT_ID_COLUMN => $account->getId(),
            Profile::USERNAME_COLUMN => $username,
            Profile::LIKES_COLUMN => WorkloadRunCommand::STALE_LIKES,
            Profile::LAST_REFRESHED_AT_COLUMN => $now->subDays(3),
            Profile::NEXT_REFRESH_AT_COLUMN => $now->addDay(),
        ]);
    }

    private function pushJob(Profile $profile): void
    {
        $this->queueWorker->clear(self::QUEUE_NAME);
        $this->jobDispatcherService->dispatch((new RefreshProfileJob($profile->getAccountId(), $profile->getUsername()))->onQueue(self::QUEUE_NAME));
    }

    private function killWorkerDuringRequest(Account $account, Profile $profile): float
    {
        $worker = $this->queueWorker->start(self::QUEUE_NAME);
        $this->waitUntil(fn () => $this->scriptStore->remaining($account->getBrowserId()) === 1, 30);
        $pid = $worker->getPid();
        $worker->signal(SIGKILL);
        $worker->wait();
        $killedAt = microtime(true);

        $state = $this->state($profile);
        $this->logger->info('worker killed', $this->logContext($profile) + ['pid' => $pid, 'state' => $state]);
        $this->line('Worker killed with SIGKILL while the upstream request was in flight.');
        $this->table(['After the kill', 'Value'], $this->rows($state));

        return $killedAt;
    }

    private function startWorkerAndWait(Profile $profile): bool
    {
        $worker = $this->queueWorker->start(self::QUEUE_NAME);
        $this->logger->info('worker started', $this->logContext($profile) + ['pid' => $worker->getPid()]);
        $this->line('A new worker was started.');

        $ranAgain = $this->waitUntil(
            fn () => $this->refreshAttemptService->getByProfileId($profile->getId())->isNotEmpty() && $this->queueSize() === 0,
            $this->timeout,
        );
        $worker->stop(5);

        return $ranAgain;
    }

    private function finish(Account $account, Profile $profile, bool $ranAgain, float|string $secondsToRecovery): int
    {
        $attempts = $this->refreshAttemptService->getByProfileId($profile->getId());
        $refreshed = $this->profileService->findByUsername($profile->getUsername());
        $state = [
            'Seconds from the kill to the end of the second run' => $secondsToRecovery,
            ...$this->state($profile),
            'Revision' => $refreshed?->getRevision(),
            'Attempts' => $attempts->map(fn (RefreshAttempt $attempt) => "attempt {$attempt->getAttempt()} {$attempt->getOutcome()->value}")->implode(', '),
            'Upstream requests' => json_encode($this->scriptStore->stats($account->getBrowserId())),
        ];
        $this->table(['After the new worker', 'Value'], $this->rows($state));

        $context = $this->logContext($profile) + ['state' => $state];
        $recovered = $ranAgain
            && $refreshed?->getLikes() === WorkloadRunCommand::LATEST_LIKES
            && $attempts->count() === 1
            && $attempts->first()->getAttempt() === 2;

        if (! $recovered) {
            $this->logger->error('command failed, job did not recover', $context);
            $this->error('The job did not recover as expected.');

            return self::FAILURE;
        }

        $this->logger->info('command ended', $context);
        $this->info('The job ran again once, as attempt 2, and the profile was written once.');

        return self::SUCCESS;
    }

    private function logContext(Profile $profile): array
    {
        return ['command' => $this->getName(), 'account_id' => $profile->getAccountId(), 'username' => $profile->getUsername()];
    }

    private function state(Profile $profile): array
    {
        $username = $profile->getUsername();

        return [
            'Jobs in the queue (ready, delayed and reserved)' => $this->queueSize(),
            'Jobs reserved' => $this->redis->connection()->zcard('queues:'.self::QUEUE_NAME.':reserved'),
            'Overlap lock held' => count($this->redis->connection()->keys("*overlap*:profile:{$username}")) > 0 ? 'yes' : 'no',
            'Account funnel keys' => count($this->redis->connection()->keys("onlyfans:account:{$profile->getAccountId()}*")),
            'Likes' => $this->profileService->findByUsername($username)?->getLikes(),
            'Attempt rows' => $this->refreshAttemptService->getByProfileId($profile->getId())->count(),
        ];
    }

    private function rows(array $values): array
    {
        return array_map(null, array_keys($values), $values);
    }

    private function waitUntil(callable $condition, int $seconds): bool
    {
        $deadline = microtime(true) + $seconds;

        while (! $condition()) {
            if (microtime(true) > $deadline) {
                return false;
            }

            usleep(self::POLL_MICROSECONDS);
        }

        return true;
    }

    private function queueSize(): int
    {
        return $this->queue->connection('redis')->size(self::QUEUE_NAME);
    }

    private function deletePreviousRun(): void
    {
        $accountId = $this->redis->connection()->get(self::LAST_RUN_KEY);

        if ($accountId === null || $accountId === false) {
            return;
        }

        $this->refreshAttemptService->deleteByAccountId((int) $accountId);
        $this->profileService->deleteByAccountId((int) $accountId);
    }
}
