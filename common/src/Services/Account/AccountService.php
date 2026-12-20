<?php

declare(strict_types=1);

namespace FansApi\Common\Services\Account;

use FansApi\Common\Managers\Account\AccountManager;
use FansApi\Common\Models\Account;
use FansApi\Common\Validators\Account\AccountValidator;

class AccountService
{
    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public function __construct(
        private AccountManager $accountManager,
        private AccountValidator $accountValidator,
    ) {
    }

    public function findById(int $id): ?Account
    {
        return $this->accountManager->findById($id);
    }

    public function create(array $attributes): Account
    {
        $this->accountValidator->validate($attributes);

        return $this->accountManager->create($attributes);
    }

    public function createWithRandomBrowserId(string $name): Account
    {
        return $this->create([
            Account::NAME_COLUMN => $name,
            Account::BROWSER_ID_COLUMN => bin2hex(random_bytes(20)),
            Account::USER_AGENT_COLUMN => self::USER_AGENT,
        ]);
    }
}
