<?php

declare(strict_types=1);

namespace FansApi\Common\Jobs;

use FansApi\Common\Domain\Services\AccountGuard\AccountGuardService;
use FansApi\Common\Enums\RefreshAction;
use FansApi\Common\Exceptions\RefreshFailedException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Psr\Log\LoggerInterface;
use Throwable;

class RefreshProfileJob extends BaseJob implements ShouldBeUnique
{
    private const OVERLAP_RELEASE_SECONDS = 5;

    public const QUEUE_NAME = 'profile_refresh';

    public int $uniqueFor = 3600;

    public function __construct(private int $accountId, private string $username)
    {
        $this->onQueue(self::QUEUE_NAME);
    }

    public function uniqueId(): string
    {
        return $this->username;
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("profile:{$this->username}"))
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter($this->timeout * 2),
        ];
    }

    public function handle(AccountGuardService $guard, LoggerInterface $logger): void
    {
        $logger->info('profile refresh job started', $this->logContext());

        $decision = $guard->refresh($this->accountId, $this->username, $this->job?->getJobId(), $this->attempts());

        $logger->info('profile refresh job finished', $this->logContext() + [
            'action' => $decision->getAction()->value,
            'delay' => $decision->getDelay(),
        ]);

        match ($decision->getAction()) {
            RefreshAction::Done => null,
            RefreshAction::Release => $this->release($decision->getDelay()),
            RefreshAction::Retry => throw $decision->getFailure(),
            RefreshAction::Fail => $this->fail($decision->getFailure()),
        };
    }

    public function failed(Throwable $exception): void
    {
        if ($exception instanceof RefreshFailedException && $exception->getOutcome()->isPermanentFailure()) {
            return;
        }

        app(LoggerInterface::class)->error('profile refresh job failed', $this->logContext() + [
            'exception' => $exception::class,
            'error' => $exception->getMessage(),
        ]);
    }

    private function logContext(): array
    {
        return [
            'account_id' => $this->accountId,
            'username' => $this->username,
            'job_id' => $this->job?->getJobId(),
            'attempt' => $this->attempts(),
        ];
    }
}
