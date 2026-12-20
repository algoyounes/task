<?php

declare(strict_types=1);

namespace FansApi\Common\Domain\Services\AccountGuard;

use AlgoYounes\CircuitBreaker\Exceptions\CircuitAlreadyOpenedException;
use AlgoYounes\CircuitBreaker\Managers\CircuitManager;
use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\DTO\AccountGuard\RefreshDecision;
use FansApi\Common\Enums\RefreshAction;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Exceptions\RefreshFailedException;
use FansApi\Common\Services\Account\AccountService;
use Illuminate\Contracts\Redis\Factory;
use Psr\Log\LoggerInterface;
use Throwable;

class AccountGuardService
{
    private const ACCOUNT_SLOTS = 2;
    private const SLOT_SECONDS = 60;
    private const MAX_RELEASE_SECONDS = 60;

    public function __construct(
        private ProfileRefresherContract $profileRefresher,
        private AccountService $accountService,
        private CircuitManager $circuitManager,
        private Factory $redis,
        private LoggerInterface $logger,
    ) {
    }

    public function refresh(int $accountId, string $username, ?string $jobId, int $attempt): RefreshDecision
    {
        return $this->redis->connection()
            ->funnel($this->key($accountId))
            ->limit(self::ACCOUNT_SLOTS)
            ->releaseAfter(self::SLOT_SECONDS)
            ->block(0)
            ->then(
                fn () => $this->refreshBehindBreaker($accountId, $username, $jobId, $attempt),
                fn () => $this->release($accountId, $username, $jobId, $attempt, 'account funnel full, job released'),
            );
    }

    private function refreshBehindBreaker(int $accountId, string $username, ?string $jobId, int $attempt): RefreshDecision
    {
        $result = $this->circuitManager->run($this->key($accountId), function () use ($accountId, $username, $jobId, $attempt) {
            $outcome = $this->profileRefresher->refresh($this->accountService->findById($accountId), $username, $jobId, $attempt);

            if ($outcome->isTemporaryFailure()) {
                throw new RefreshFailedException($outcome, "Refresh of {$username} ended with {$outcome->value}");
            }

            return $outcome;
        });

        if ($result->isSuccess()) {
            $outcome = $result->getResult();

            return $outcome->isPermanentFailure()
                ? new RefreshDecision(RefreshAction::Fail, failure: new RefreshFailedException($outcome, "Refresh of {$username} ended with {$outcome->value}"))
                : new RefreshDecision(RefreshAction::Done);
        }

        $error = $result->getError();

        return match (true) {
            $error instanceof RefreshFailedException && $error->getOutcome() === RefreshOutcome::TemporaryError => new RefreshDecision(RefreshAction::Retry, failure: $error),
            $error instanceof CircuitAlreadyOpenedException => $this->release($accountId, $username, $jobId, $attempt, 'account circuit open, job released'),
            $error instanceof RefreshFailedException && $error->getOutcome() === RefreshOutcome::RateLimited => $this->release($accountId, $username, $jobId, $attempt, 'account rate limited, job released'),
            default => $this->releaseAfterError($accountId, $username, $jobId, $attempt, $error),
        };
    }

    private function release(int $accountId, string $username, ?string $jobId, int $attempt, string $message): RefreshDecision
    {
        $delay = $this->delay($attempt);
        $this->logger->info($message, ['account_id' => $accountId, 'username' => $username, 'job_id' => $jobId, 'attempt' => $attempt, 'delay' => $delay]);

        return new RefreshDecision(RefreshAction::Release, $delay);
    }

    private function releaseAfterError(int $accountId, string $username, ?string $jobId, int $attempt, Throwable $error): RefreshDecision
    {
        $delay = $this->delay($attempt);
        $this->logger->error('account refresh error, job released', [
            'account_id' => $accountId,
            'username' => $username,
            'job_id' => $jobId,
            'attempt' => $attempt,
            'delay' => $delay,
            'exception' => $error::class,
            'error' => $error->getMessage(),
        ]);

        return new RefreshDecision(RefreshAction::Release, $delay);
    }

    private function delay(int $attempt): int
    {
        return random_int(1, min(self::MAX_RELEASE_SECONDS, 2 ** max(1, $attempt)));
    }

    private function key(int $accountId): string
    {
        return "onlyfans:account:{$accountId}";
    }
}
