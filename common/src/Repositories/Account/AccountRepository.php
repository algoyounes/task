<?php

declare(strict_types=1);

namespace FansApi\Common\Repositories\Account;

use FansApi\Common\Models\Account;

class AccountRepository
{
    public function findById(int $id): ?Account
    {
        return Account::query()->find($id);
    }

    public function create(array $attributes): Account
    {
        return Account::query()->create($attributes);
    }
}
