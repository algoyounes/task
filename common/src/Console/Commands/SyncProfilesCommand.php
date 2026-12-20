<?php

declare(strict_types=1);

namespace FansApi\Common\Console\Commands;

use Carbon\CarbonImmutable;
use FansApi\Common\Domain\Services\AccountGuard\AccountGuardService;
use FansApi\Common\Enums\RefreshAction;
use FansApi\Common\Exceptions\RefreshFailedException;
use FansApi\Common\Jobs\RefreshProfileJob;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Account\AccountService;
use FansApi\Common\Services\JobDispatcher\JobDispatcherService;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Validators\Profile\ProfileValidator;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Psr\Log\LoggerInterface;
use Throwable;

class SyncProfilesCommand extends Command
{
    protected $signature = 'profiles:sync
        {--username= : Refresh this profile only, due or not, stored or new}
        {--account= : Account id: narrows the due profiles, or sends the request for --username (a new account by default)}
        {--now : With --username, refresh in this process and print the result}
        {--chunk=100 : Profiles read from the database at a time}
        {--limit= : Most jobs to queue in one run}';

    protected $description = 'Queue a refresh for every due profile, or refresh one profile by username';

    private ?string $username = null;
    private ?int $accountId = null;
    private bool $now = false;
    private int $chunk = 100;
    private ?int $limit = null;

    public function __construct(
        private AccountService $accountService,
        private ProfileService $profileService,
        private AccountGuardService $accountGuardService,
        private JobDispatcherService $jobDispatcherService,
        private ProfileValidator $profileValidator,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    private function setOptions(): void
    {
        $this->username = $this->option('username');
        $this->accountId = $this->option('account') === null ? null : (int) $this->option('account');
        $this->now = (bool) $this->option('now');
        $this->chunk = (int) $this->option('chunk');
        $this->limit = $this->option('limit') === null ? null : (int) $this->option('limit');
    }

    public function handle(): int
    {
        $this->setOptions();
        $this->logger->info('command started', $this->logContext() + ['now' => $this->now, 'limit' => $this->limit]);

        return $this->username === null ? $this->syncDueProfiles() : $this->syncUsername($this->username);
    }

    private function syncDueProfiles(): int
    {
        $startedAt = hrtime(true);

        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($this->profileService->getDueProfiles(CarbonImmutable::now(), $this->accountId, $this->chunk) as $profile) {
            $counts[$this->queue($profile)]++;

            if ($counts['queued'] === $this->limit) {
                break;
            }
        }

        $this->logger->info('command ended', $this->logContext() + [
            ...$counts,
            'duration_ms' => intdiv(hrtime(true) - $startedAt, 1000000),
        ]);
        $summary = sprintf('Queued %d %s, skipped %d with a pending job, failed %d.', $counts['queued'], Str::plural('profile', $counts['queued']), $counts['skipped'], $counts['failed']);
        $counts['failed'] === 0 ? $this->components->info($summary) : $this->components->error($summary);

        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function queue(Profile $profile): string
    {
        try {
            return $this->jobDispatcherService->dispatch(new RefreshProfileJob($profile->getAccountId(), $profile->getUsername())) ? 'queued' : 'skipped';
        } catch (Throwable $exception) {
            $this->logger->error('could not queue a profile refresh', [
                'command' => $this->getName(),
                'profile_id' => $profile->getId(),
                'account_id' => $profile->getAccountId(),
                'error' => $exception->getMessage(),
            ]);

            return 'failed';
        }
    }

    private function syncUsername(string $username): int
    {
        try {
            $this->profileValidator->validate([Profile::USERNAME_COLUMN => $username], ProfileValidator::ACTION_FETCH);
        } catch (ValidationException $exception) {
            $this->logger->warning('invalid username', $this->logContext() + ['error' => $exception->getMessage()]);
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $account = $this->account();

        if ($account === null) {
            $this->logger->error('account not found', $this->logContext());
            $this->components->error("Account {$this->accountId} does not exist.");

            return self::FAILURE;
        }

        if ($this->now) {
            return $this->refreshNow($account->getId(), $username);
        }

        if (! $this->jobDispatcherService->dispatch(new RefreshProfileJob($account->getId(), $username))) {
            $this->logger->info('profile refresh already pending', $this->logContext() + ['account_id' => $account->getId()]);
            $this->components->warn("A refresh of {$username} is already pending.");

            return self::FAILURE;
        }

        $this->logger->info('profile refresh queued', $this->logContext() + ['account_id' => $account->getId()]);
        $this->components->info("{$username} queued for account {$account->getId()}.");
        $this->components->twoColumnDetail('Follow it', "storage/logs/laravel.log, username {$username}");
        $this->newLine();

        return self::SUCCESS;
    }

    private function refreshNow(int $accountId, string $username): int
    {
        $decision = $this->accountGuardService->refresh($accountId, $username, null, 1);

        if ($decision->getAction() === RefreshAction::Release) {
            $this->logger->warning('profile refresh not done, account busy', $this->logContext() + ['account_id' => $accountId, 'delay' => $decision->getDelay()]);
            $this->components->error("{$username} not refreshed: the account is busy, rate limited or its breaker is open.");
            $this->components->twoColumnDetail('Retry in', "{$decision->getDelay()} s");
            $this->newLine();

            return self::FAILURE;
        }

        $failure = $decision->getFailure();
        $profile = $this->profileService->findByUsername($username);
        $this->logger->info('command ended', $this->logContext() + [
            'account_id' => $accountId,
            'outcome' => $failure?->getOutcome()->value ?? 'succeeded',
            'http_status' => $failure?->getStatus(),
            'error' => $failure?->getMessage(),
            'likes' => $profile?->getLikes(),
            'next_refresh_at' => $profile?->getNextRefreshAt()?->toDateTimeString(),
        ]);
        $failure === null
            ? $this->components->info("{$username} refreshed through account {$accountId}.")
            : $this->components->error("{$username} not refreshed through account {$accountId}.");
        $this->printDetails($this->details($profile, $failure));

        return $failure === null ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string, string>
     */
    private function details(?Profile $profile, ?RefreshFailedException $failure): array
    {
        $attempt = $profile?->getRefreshAttempts()->last();

        return array_filter([
            'Outcome' => $failure?->getOutcome()->value,
            'HTTP status' => (string) ($failure?->getStatus() ?? $attempt?->getHttpStatus() ?? ''),
            'Error' => $failure === null ? null : $attempt?->getError() ?? $failure->getMessage(),
            $failure === null ? 'Likes' : 'Stored likes' => $profile?->getLikes() === null ? null : number_format($profile->getLikes()),
            'Revision' => $profile === null ? null : (string) $profile->getRevision(),
            'Duration' => $attempt === null ? null : "{$attempt->getDurationMs()} ms",
            'Last refreshed' => $profile?->getLastRefreshedAt()?->toDateTimeString(),
            'Next refresh' => $profile?->getNextRefreshAt() === null ? null : "{$profile->getNextRefreshAt()->toDateTimeString()} ({$profile->getNextRefreshAt()->diffForHumans()})",
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    /**
     * @param array<string, string> $details
     */
    private function printDetails(array $details): void
    {
        foreach ($details as $label => $value) {
            $this->components->twoColumnDetail($label, $value);
        }

        $this->newLine();
    }

    private function logContext(): array
    {
        return ['command' => $this->getName(), 'username' => $this->username, 'account_id' => $this->accountId];
    }

    private function account(): ?Account
    {
        return $this->accountId === null
            ? $this->accountService->createWithRandomBrowserId('sync '.now()->format('Y-m-d H:i:s.u'))
            : $this->accountService->findById($this->accountId);
    }
}
