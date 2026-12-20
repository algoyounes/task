<?php

declare(strict_types=1);

namespace FansApi\Common\Domain\Services\ProfileRefresh;

use Carbon\CarbonImmutable;
use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\Database\ManagesDatabaseTransactions;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Exceptions\RefreshFailedException;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Modules\OnlyFans\OnlyFansProfileApiService;
use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

class ProfileRefreshService implements ProfileRefresherContract
{
    use ManagesDatabaseTransactions;

    public function __construct(
        private OnlyFansProfileApiService $onlyFansProfileApiService,
        private ProfileService $profileService,
        private RefreshAttemptService $refreshAttemptService,
        private RefreshInterval $refreshInterval,
        private LoggerInterface $logger,
    ) {
    }

    public function refresh(Account $account, string $username, ?string $jobId = null, int $attempt = 1): RefreshOutcome
    {
        $profile = $this->profileService->findByUsername($username);
        $startedAt = hrtime(true);

        try {
            $profileResponse = $this->onlyFansProfileApiService->getProfile($account, $username);
        } catch (RefreshFailedException $exception) {
            $profileResponse = $exception;
        }

        $attributes = [
            RefreshAttempt::ACCOUNT_ID_COLUMN => $account->getId(),
            RefreshAttempt::JOB_ID_COLUMN => $jobId,
            RefreshAttempt::ATTEMPT_COLUMN => $attempt,
            RefreshAttempt::DURATION_MS_COLUMN => intdiv(hrtime(true) - $startedAt, 1000000),
        ];

        if ($profileResponse instanceof ProfileResponse) {
            $profile ??= $this->create($account, $username);
            $refreshAttempt = $this->store($profile, $profileResponse, $attributes);
        } else {
            $refreshAttempt = $this->fail($profile, $profileResponse, $attributes);
        }

        $this->log($account, $username, $profile, $refreshAttempt);

        return $refreshAttempt->getOutcome();
    }

    private function create(Account $account, string $username): Profile
    {
        try {
            return $this->profileService->findByUsername($username) ?? $this->profileService->create([
                Profile::ACCOUNT_ID_COLUMN => $account->getId(),
                Profile::USERNAME_COLUMN => $username,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->profileService->findByUsername($username);
        }
    }

    private function store(Profile $profile, ProfileResponse $profileResponse, array $attributes): RefreshAttempt
    {
        $now = CarbonImmutable::now();

        return $this->databaseTransaction(function () use ($profile, $profileResponse, $attributes, $now) {
            $outcome = $this->profileService->applyProfileResponse(
                $profile,
                $profileResponse,
                $now,
                $this->refreshInterval->afterSuccess($profileResponse->getLikes(), $now),
            )
                ? RefreshOutcome::Succeeded
                : RefreshOutcome::Stale;

            $outcome === RefreshOutcome::Stale && $this->profileService->markAttempted($profile, $now);

            return $this->refreshAttemptService->create($attributes + [
                RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
                RefreshAttempt::OUTCOME_COLUMN => $outcome,
                RefreshAttempt::HTTP_STATUS_COLUMN => 200,
                RefreshAttempt::REVISION_COLUMN => $profileResponse->getRevision(),
            ]);
        });
    }

    private function fail(?Profile $profile, RefreshFailedException $failure, array $attributes): RefreshAttempt
    {
        $attributes += [
            RefreshAttempt::OUTCOME_COLUMN => $failure->getOutcome(),
            RefreshAttempt::HTTP_STATUS_COLUMN => $failure->getStatus(),
            RefreshAttempt::ERROR_COLUMN => mb_substr($failure->getMessage(), 0, 255),
            RefreshAttempt::RESPONSE_SAMPLE_COLUMN => $failure->getResponseSample(),
        ];

        if ($profile === null) {
            return new RefreshAttempt($attributes);
        }

        $now = CarbonImmutable::now();

        return $this->databaseTransaction(function () use ($profile, $failure, $attributes, $now) {
            $this->profileService->markFailed(
                $profile,
                $failure->getOutcome(),
                $failure->getStatus(),
                $now,
                $this->refreshInterval->afterFailure($failure->getOutcome(), $profile->getLikes(), $now),
            );

            return $this->refreshAttemptService->create($attributes + [RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId()]);
        });
    }

    private function log(Account $account, string $username, ?Profile $profile, RefreshAttempt $refreshAttempt): void
    {
        $context = [
            'account_id' => $account->getId(),
            'profile_id' => $profile?->getId(),
            'username' => $username,
            'job_id' => $refreshAttempt->getJobId(),
            'attempt' => $refreshAttempt->getAttempt(),
            'outcome' => $refreshAttempt->getOutcome()->value,
            'http_status' => $refreshAttempt->getHttpStatus(),
            'revision' => $refreshAttempt->getRevision(),
            'error' => $refreshAttempt->getError(),
            'duration_ms' => $refreshAttempt->getDurationMs(),
        ];

        match ($refreshAttempt->getOutcome()) {
            RefreshOutcome::Succeeded => $this->logger->info('profile refresh succeeded', $context),
            RefreshOutcome::Stale => $this->logger->info('profile refresh returned no newer revision', $context),
            RefreshOutcome::RateLimited => $this->logger->warning('upstream rate limited the profile refresh', $context),
            RefreshOutcome::TemporaryError => $this->logger->warning('profile refresh hit a temporary error', $context),
            RefreshOutcome::InvalidResponse => $this->logger->error('invalid upstream profile response', $context),
            RefreshOutcome::SignatureRejected => $this->logger->error('upstream rejected the request signature', $context),
            RefreshOutcome::PermanentError => $this->logger->error('profile refresh failed permanently', $context),
        };
    }
}
