<?php

declare(strict_types=1);

namespace FansApi\Common\Repositories\RefreshAttempt;

use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefreshAttemptRepository
{
    public function create(array $attributes): RefreshAttempt
    {
        return RefreshAttempt::query()->create($attributes);
    }

    public function deleteByAccountId(int $accountId): void
    {
        RefreshAttempt::query()
            ->where(RefreshAttempt::ACCOUNT_ID_COLUMN, $accountId)
            ->orWhereIn(RefreshAttempt::PROFILE_ID_COLUMN, Profile::query()->select(Profile::ID_COLUMN)->where(Profile::ACCOUNT_ID_COLUMN, $accountId))
            ->delete();
    }

    /**
     * @return Collection<string, int>
     */
    public function countByOutcome(int $accountId): Collection
    {
        return RefreshAttempt::query()
            ->where(RefreshAttempt::ACCOUNT_ID_COLUMN, $accountId)
            ->groupBy(RefreshAttempt::OUTCOME_COLUMN)
            ->toBase()
            ->pluck(DB::raw('count(*)'), RefreshAttempt::OUTCOME_COLUMN)
            ->map(fn ($count) => (int) $count);
    }

    /**
     * @param  list<int>  $accountIds
     * @return Collection<int, int>
     */
    public function getDurationsByAccountIds(array $accountIds): Collection
    {
        return RefreshAttempt::query()
            ->whereIn(RefreshAttempt::ACCOUNT_ID_COLUMN, $accountIds)
            ->orderBy(RefreshAttempt::DURATION_MS_COLUMN)
            ->toBase()
            ->pluck(RefreshAttempt::DURATION_MS_COLUMN)
            ->map(fn ($duration) => (int) $duration);
    }

    /**
     * @return Collection<int, RefreshAttempt>
     */
    public function getByProfileId(int $profileId): Collection
    {
        return RefreshAttempt::query()
            ->where(RefreshAttempt::PROFILE_ID_COLUMN, $profileId)
            ->orderBy(RefreshAttempt::ID_COLUMN)
            ->get();
    }
}
