<?php

declare(strict_types=1);

namespace FansApi\Common\Services\RefreshAttempt;

use FansApi\Common\Managers\RefreshAttempt\RefreshAttemptManager;
use FansApi\Common\Models\RefreshAttempt;
use Illuminate\Support\Collection;

class RefreshAttemptService
{
    public function __construct(private RefreshAttemptManager $refreshAttemptManager)
    {
    }

    public function create(array $attributes): RefreshAttempt
    {
        return $this->refreshAttemptManager->create($attributes);
    }

    /**
     * @return Collection<int, RefreshAttempt>
     */
    public function getByProfileId(int $profileId): Collection
    {
        return $this->refreshAttemptManager->getByProfileId($profileId);
    }

    /**
     * @return Collection<string, int>
     */
    public function countByOutcome(int $accountId): Collection
    {
        return $this->refreshAttemptManager->countByOutcome($accountId);
    }

    /**
     * @param  list<int>  $accountIds
     * @return Collection<int, int>
     */
    public function getDurationsByAccountIds(array $accountIds): Collection
    {
        return $this->refreshAttemptManager->getDurationsByAccountIds($accountIds);
    }

    public function deleteByAccountId(int $accountId): void
    {
        $this->refreshAttemptManager->deleteByAccountId($accountId);
    }
}
