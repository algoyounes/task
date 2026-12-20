<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\Account\Cache;

use FansApi\Common\Managers\Cache\AbstractCacheManager;
use FansApi\Common\Models\Account;
use Illuminate\Container\Attributes\Scoped;

#[Scoped]
class AccountCacheManager extends AbstractCacheManager
{
    private const CACHE_KEY = 'accounts:%s';
    private const CACHE_TTL = 3600;

    public function getAccount(int $id): ?Account
    {
        $account = $this->get($this->accountKey($id));

        return $account instanceof Account ? $account : null;
    }

    public function setAccount(Account $account): bool
    {
        return $this->set($this->accountKey($account->getId()), $account, self::CACHE_TTL);
    }

    private function accountKey(int $id): string
    {
        return sprintf(self::CACHE_KEY, $id);
    }
}
