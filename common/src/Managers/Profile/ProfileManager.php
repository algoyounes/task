<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\Profile;

use Carbon\CarbonImmutable;
use FansApi\Common\DTO\Profile\AccountSummary;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Managers\Account\AccountManager;
use FansApi\Common\Models\Account;
use FansApi\Common\Managers\Profile\Cache\ProfileCacheManager;
use FansApi\Common\Managers\RefreshAttempt\Cache\RefreshAttemptCacheManager;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use FansApi\Common\Repositories\Profile\ProfileRepository;
use FansApi\Common\Repositories\RefreshAttempt\RefreshAttemptRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class ProfileManager
{
    public function __construct(
        private ProfileRepository $profileRepository,
        private ProfileCacheManager $profileCacheManager,
        private AccountManager $accountManager,
        private RefreshAttemptRepository $refreshAttemptRepository,
        private RefreshAttemptCacheManager $refreshAttemptCacheManager,
    ) {
    }

    public function findById(int $id): ?Profile
    {
        $profile = $this->profileRepository->findById($id);

        return $profile instanceof Profile ? $this->hydrate($profile) : null;
    }

    public function findByUsername(string $username): ?Profile
    {
        $profile = $this->profileCacheManager->getProfile($username);

        if ($profile instanceof Profile) {
            return $this->hydrate($profile);
        }

        $profile = $this->profileRepository->findByUsername($username);

        if (! $profile instanceof Profile) {
            return null;
        }

        $this->profileCacheManager->setProfile($profile);

        return $this->hydrate($profile);
    }

    public function countByUsername(string $username): int
    {
        return $this->profileRepository->countByUsername($username);
    }

    /**
     * @return Collection<int, Profile>
     */
    public function getByUsernameSearch(string $query): Collection
    {
        return $this->profileRepository->getByUsernameSearch($query)->map(fn (Profile $profile) => $this->hydrate($profile));
    }

    /**
     * @return LazyCollection<int, Profile>
     */
    public function getDueProfiles(CarbonImmutable $now, ?int $accountId, int $chunk): LazyCollection
    {
        return $this->profileRepository->getDueProfiles($now, $accountId, $chunk);
    }

    public function create(array $attributes): Profile
    {
        $profile = $this->profileRepository->create($attributes);
        $this->invalidate($profile);

        return $profile;
    }

    public function update(Profile $profile, array $attributes): void
    {
        $this->profileRepository->update($profile, $attributes);
        $this->invalidate($profile);
    }

    public function applyProfileResponse(Profile $profile, ProfileResponse $profileResponse, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): bool
    {
        $applied = $this->profileRepository->applyProfileResponse($profile->getId(), $profileResponse, $now, $nextRefreshAt);
        $applied && $this->invalidate($profile);

        return $applied;
    }

    public function markAttempted(Profile $profile, CarbonImmutable $now): void
    {
        $this->profileRepository->markAttempted($profile->getId(), $now);
        $this->invalidate($profile);
    }

    public function markFailed(Profile $profile, RefreshOutcome $outcome, ?int $status, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): void
    {
        $this->profileRepository->markFailed($profile->getId(), $outcome, $status, $now, $nextRefreshAt);
        $this->invalidate($profile);
    }

    public function deleteByAccountId(int $accountId): void
    {
        $usernames = $this->profileRepository->getUsernamesByAccountId($accountId);
        $this->profileRepository->deleteByAccountId($accountId);

        foreach ($usernames as $username) {
            $this->profileCacheManager->invalidate($username);
        }

        $this->profileCacheManager->invalidateAccountProfiles($accountId);
    }

    private function invalidate(Profile $profile): void
    {
        $this->profileCacheManager->invalidate($profile->getUsername());
        $this->profileCacheManager->invalidateAccountProfiles($profile->getAccountId());
    }

    private function hydrate(Profile $profile): Profile
    {
        $account = $this->accountManager->findById($profile->getAccountId());
        $account instanceof Account && $profile->setAccount($account);

        $attempts = $this->refreshAttemptCacheManager->getProfileAttempts($profile->getId());

        if (! $attempts instanceof Collection) {
            $attempts = $this->refreshAttemptRepository->getByProfileId($profile->getId());
            $this->refreshAttemptCacheManager->setProfileAttempts($profile->getId(), $attempts);
        }

        return $profile->setRefreshAttempts($attempts->each(fn (RefreshAttempt $attempt) => $attempt->setProfile($profile)));
    }

    public function summarizeAccount(int $accountId, int $latestLikes, int $staleLikes, CarbonImmutable $since): AccountSummary
    {
        return $this->profileRepository->summarizeAccount($accountId, $latestLikes, $staleLikes, $since);
    }
}
