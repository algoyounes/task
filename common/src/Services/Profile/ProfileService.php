<?php

declare(strict_types=1);

namespace FansApi\Common\Services\Profile;

use Carbon\CarbonImmutable;
use FansApi\Common\DTO\Profile\AccountSummary;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Managers\Profile\ProfileManager;
use FansApi\Common\Models\Profile;
use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use FansApi\Common\Validators\Profile\ProfileValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class ProfileService
{
    public function __construct(
        private ProfileManager $profileManager,
        private ProfileValidator $profileValidator,
    ) {
    }

    public function findByUsername(string $username): ?Profile
    {
        return $this->profileManager->findByUsername($username);
    }

    public function countByUsername(string $username): int
    {
        return $this->profileManager->countByUsername($username);
    }

    /**
     * @return Collection<int, Profile>
     */
    public function getByUsernameSearch(string $query): Collection
    {
        return $this->profileManager->getByUsernameSearch($query);
    }

    /**
     * @return LazyCollection<int, Profile>
     */
    public function getDueProfiles(CarbonImmutable $now, ?int $accountId, int $chunk): LazyCollection
    {
        return $this->profileManager->getDueProfiles($now, $accountId, $chunk);
    }

    public function create(array $attributes): Profile
    {
        $this->profileValidator->validate($attributes);

        return $this->profileManager->create($attributes);
    }

    public function update(Profile $profile, array $attributes): void
    {
        $this->profileValidator->validate($attributes, ProfileValidator::ACTION_UPDATE);
        $this->profileManager->update($profile, $attributes);
    }

    public function applyProfileResponse(Profile $profile, ProfileResponse $profileResponse, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): bool
    {
        return $this->profileManager->applyProfileResponse($profile, $profileResponse, $now, $nextRefreshAt);
    }

    public function markAttempted(Profile $profile, CarbonImmutable $now): void
    {
        $this->profileManager->markAttempted($profile, $now);
    }

    public function markFailed(Profile $profile, RefreshOutcome $outcome, ?int $status, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): void
    {
        $this->profileManager->markFailed($profile, $outcome, $status, $now, $nextRefreshAt);
    }

    public function deleteByAccountId(int $accountId): void
    {
        $this->profileManager->deleteByAccountId($accountId);
    }

    public function summarizeAccount(int $accountId, int $latestLikes, int $staleLikes, CarbonImmutable $since): AccountSummary
    {
        return $this->profileManager->summarizeAccount($accountId, $latestLikes, $staleLikes, $since);
    }
}
