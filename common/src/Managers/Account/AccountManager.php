<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\Account;

use FansApi\Common\Managers\Account\Cache\AccountCacheManager;
use FansApi\Common\Managers\Profile\Cache\ProfileCacheManager;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Repositories\Account\AccountRepository;
use FansApi\Common\Repositories\Profile\ProfileRepository;
use Illuminate\Support\Collection;

class AccountManager
{
    public function __construct(
        private AccountRepository $accountRepository,
        private AccountCacheManager $accountCacheManager,
        private ProfileRepository $profileRepository,
        private ProfileCacheManager $profileCacheManager,
    ) {
    }

    public function findById(int $id): ?Account
    {
        $account = $this->accountCacheManager->getAccount($id);

        if ($account instanceof Account) {
            return $this->hydrate($account);
        }

        $account = $this->accountRepository->findById($id);

        if (! $account instanceof Account) {
            return null;
        }

        $this->accountCacheManager->setAccount($account);

        return $this->hydrate($account);
    }

    private function hydrate(Account $account): Account
    {
        $profiles = $this->profileCacheManager->getAccountProfiles($account->getId());

        if (! $profiles instanceof Collection) {
            $profiles = $this->profileRepository->getByAccountId($account->getId());
            $this->profileCacheManager->setAccountProfiles($account->getId(), $profiles);
        }

        return $account->setProfiles($profiles->each(fn (Profile $profile) => $profile->setAccount($account)));
    }

    public function create(array $attributes): Account
    {
        return $this->accountRepository->create($attributes);
    }
}
