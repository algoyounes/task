<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\RefreshAttempt\Cache;

use FansApi\Common\Managers\Cache\AbstractCacheManager;
use FansApi\Common\Models\RefreshAttempt;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Collection;

#[Scoped]
class RefreshAttemptCacheManager extends AbstractCacheManager
{
    private const CACHE_KEY = 'refresh_attempts:profile:%s';
    private const CACHE_TTL = 300;

    /**
     * @return Collection<int, RefreshAttempt>|null
     */
    public function getProfileAttempts(int $profileId): ?Collection
    {
        $attempts = $this->get($this->profileAttemptsKey($profileId));

        return $attempts instanceof Collection ? $attempts : null;
    }

    /**
     * @param Collection<int, RefreshAttempt> $attempts
     */
    public function setProfileAttempts(int $profileId, Collection $attempts): bool
    {
        return $this->set($this->profileAttemptsKey($profileId), $attempts, self::CACHE_TTL);
    }

    public function invalidateProfileAttempts(int $profileId): bool
    {
        return $this->delete($this->profileAttemptsKey($profileId));
    }

    private function profileAttemptsKey(int $profileId): string
    {
        return sprintf(self::CACHE_KEY, $profileId);
    }
}
