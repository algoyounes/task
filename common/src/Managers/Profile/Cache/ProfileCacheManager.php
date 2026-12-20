<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\Profile\Cache;

use FansApi\Common\Managers\Cache\AbstractCacheManager;
use FansApi\Common\Models\Profile;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Collection;

#[Scoped]
class ProfileCacheManager extends AbstractCacheManager
{
    private const CACHE_KEY = 'profiles:%s';
    private const ACCOUNT_CACHE_KEY = 'profiles:account:%s';
    private const CACHE_TTL = 300;

    public function getProfile(string $username): ?Profile
    {
        $profile = $this->get($this->profileKey($username));

        return $profile instanceof Profile ? $profile : null;
    }

    public function setProfile(Profile $profile): bool
    {
        return $this->set($this->profileKey($profile->getUsername()), $profile, self::CACHE_TTL);
    }

    public function invalidate(string $username): bool
    {
        return $this->delete($this->profileKey($username));
    }

    /**
     * @return Collection<int, Profile>|null
     */
    public function getAccountProfiles(int $accountId): ?Collection
    {
        $profiles = $this->get($this->accountProfilesKey($accountId));

        return $profiles instanceof Collection ? $profiles : null;
    }

    /**
     * @param Collection<int, Profile> $profiles
     */
    public function setAccountProfiles(int $accountId, Collection $profiles): bool
    {
        return $this->set($this->accountProfilesKey($accountId), $profiles, self::CACHE_TTL);
    }

    public function invalidateAccountProfiles(int $accountId): bool
    {
        return $this->delete($this->accountProfilesKey($accountId));
    }

    private function accountProfilesKey(int $accountId): string
    {
        return sprintf(self::ACCOUNT_CACHE_KEY, $accountId);
    }

    private function profileKey(string $username): string
    {
        return sprintf(self::CACHE_KEY, $username);
    }
}
