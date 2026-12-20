<?php

declare(strict_types=1);

namespace FansApi\Common\Repositories\Profile;

use Carbon\CarbonImmutable;
use FansApi\Common\DTO\Profile\AccountSummary;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Profile;
use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class ProfileRepository
{
    private const SEARCH_LIMIT = 20;

    public function findById(int $id): ?Profile
    {
        return Profile::query()->find($id);
    }

    public function findByUsername(string $username): ?Profile
    {
        return Profile::query()->where(Profile::USERNAME_COLUMN, $username)->first();
    }

    public function countByUsername(string $username): int
    {
        return Profile::query()->where(Profile::USERNAME_COLUMN, $username)->count();
    }

    /**
     * @return Collection<int, Profile>
     */
    public function getByUsernameSearch(string $query): Collection
    {
        return Profile::search($query)->take(self::SEARCH_LIMIT)->get();
    }

    /**
     * @return Collection<int, Profile>
     */
    public function getByAccountId(int $accountId): Collection
    {
        return Profile::query()->where(Profile::ACCOUNT_ID_COLUMN, $accountId)->orderBy(Profile::ID_COLUMN)->get()->toBase();
    }

    /**
     * @return Collection<int, string>
     */
    public function getUsernamesByAccountId(int $accountId): Collection
    {
        return Profile::query()->where(Profile::ACCOUNT_ID_COLUMN, $accountId)->pluck(Profile::USERNAME_COLUMN);
    }

    public function deleteByAccountId(int $accountId): void
    {
        Profile::query()->where(Profile::ACCOUNT_ID_COLUMN, $accountId)->delete();
    }

    public function summarizeAccount(int $accountId, int $latestLikes, int $staleLikes, CarbonImmutable $since): AccountSummary
    {
        return AccountSummary::createFromArray((array) Profile::query()
            ->where(Profile::ACCOUNT_ID_COLUMN, $accountId)
            ->selectRaw('count(*) as `rows`')
            ->selectRaw('count(distinct username) as `usernames`')
            ->selectRaw('sum(likes = ?) as `latest`', [$latestLikes])
            ->selectRaw('sum(likes = 0) as `empty`')
            ->selectRaw('sum(likes = ?) as `stale`', [$staleLikes])
            ->selectRaw('sum(last_refreshed_at >= ?) as `marked_refreshed`', [$since])
            ->selectRaw('max(last_refreshed_at) as `last_refreshed_at`')
            ->toBase()
            ->first(), $since);
    }

    public function applyProfileResponse(int $profileId, ProfileResponse $profileResponse, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): bool
    {
        return Profile::query()
            ->whereKey($profileId)
            ->where(Profile::REVISION_COLUMN, '<', $profileResponse->getRevision())
            ->update([
                Profile::LIKES_COLUMN => $profileResponse->getLikes(),
                Profile::REVISION_COLUMN => $profileResponse->getRevision(),
                Profile::PAYLOAD_COLUMN => json_encode($profileResponse->getPayload()),
                Profile::LAST_ATTEMPT_AT_COLUMN => $now,
                Profile::LAST_REFRESHED_AT_COLUMN => $now,
                Profile::NEXT_REFRESH_AT_COLUMN => $nextRefreshAt,
                Profile::UPDATED_AT_COLUMN => $now,
            ]) === 1;
    }

    public function markAttempted(int $profileId, CarbonImmutable $now): void
    {
        Profile::query()->whereKey($profileId)->update([
            Profile::LAST_ATTEMPT_AT_COLUMN => $now,
            Profile::UPDATED_AT_COLUMN => $now,
        ]);
    }

    public function markFailed(int $profileId, RefreshOutcome $outcome, ?int $status, CarbonImmutable $now, CarbonImmutable $nextRefreshAt): void
    {
        Profile::query()->whereKey($profileId)->update([
            Profile::LAST_ATTEMPT_AT_COLUMN => $now,
            Profile::LAST_FAILURE_AT_COLUMN => $now,
            Profile::LAST_FAILURE_OUTCOME_COLUMN => $outcome->value,
            Profile::LAST_FAILURE_STATUS_COLUMN => $status,
            Profile::NEXT_REFRESH_AT_COLUMN => $nextRefreshAt,
            Profile::UPDATED_AT_COLUMN => $now,
        ]);
    }

    /**
     * @return LazyCollection<int, Profile>
     */
    public function getDueProfiles(CarbonImmutable $now, ?int $accountId, int $chunk): LazyCollection
    {
        return LazyCollection::make(function () use ($now, $accountId, $chunk) {
            $cursor = null;

            do {
                $page = Profile::query()
                    ->where(Profile::NEXT_REFRESH_AT_COLUMN, '<=', $now)
                    ->when($accountId !== null, fn ($query) => $query->where(Profile::ACCOUNT_ID_COLUMN, $accountId))
                    ->orderBy(Profile::NEXT_REFRESH_AT_COLUMN)
                    ->orderBy(Profile::ID_COLUMN)
                    ->cursorPaginate($chunk, cursor: $cursor);

                foreach ($page->items() as $profile) {
                    yield $profile;
                }

                $cursor = $page->nextCursor();
            } while ($cursor !== null);
        });
    }

    public function create(array $attributes): Profile
    {
        return Profile::query()->create($attributes);
    }

    public function update(Profile $profile, array $attributes): void
    {
        $profile->fill($attributes)->save();
    }
}
