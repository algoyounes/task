<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\RefreshAttempt;

use FansApi\Common\Managers\Account\AccountManager;
use FansApi\Common\Managers\Profile\ProfileManager;
use FansApi\Common\Managers\RefreshAttempt\Cache\RefreshAttemptCacheManager;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Repositories\RefreshAttempt\RefreshAttemptRepository;
use Illuminate\Support\Collection;

class RefreshAttemptManager
{
    public function __construct(
        private RefreshAttemptRepository $refreshAttemptRepository,
        private ProfileManager $profileManager,
        private AccountManager $accountManager,
        private RefreshAttemptCacheManager $refreshAttemptCacheManager,
    ) {
    }

    public function create(array $attributes): RefreshAttempt
    {
        $attempt = $this->refreshAttemptRepository->create($attributes);
        $this->refreshAttemptCacheManager->invalidateProfileAttempts($attempt->getProfileId());

        return $attempt;
    }

    /**
     * @return Collection<int, RefreshAttempt>
     */
    public function getByProfileId(int $profileId): Collection
    {
        $attempts = $this->profileManager->findById($profileId)?->getRefreshAttempts() ?? new Collection();

        return $attempts->map(fn (RefreshAttempt $attempt) => $this->hydrate($attempt));
    }

    /**
     * @return Collection<string, int>
     */
    public function countByOutcome(int $accountId): Collection
    {
        return $this->refreshAttemptRepository->countByOutcome($accountId);
    }

    /**
     * @param  list<int>  $accountIds
     * @return Collection<int, int>
     */
    public function getDurationsByAccountIds(array $accountIds): Collection
    {
        return $this->refreshAttemptRepository->getDurationsByAccountIds($accountIds);
    }

    private function hydrate(RefreshAttempt $attempt): RefreshAttempt
    {
        $account = $this->accountManager->findById($attempt->getAccountId());

        return $account instanceof Account ? $attempt->setAccount($account) : $attempt;
    }

    public function deleteByAccountId(int $accountId): void
    {
        $this->refreshAttemptRepository->deleteByAccountId($accountId);
    }
}
