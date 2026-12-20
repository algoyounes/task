<?php

declare(strict_types=1);

namespace Tests\Integration\Account;

use FansApi\Common\Models\Account;
use FansApi\Common\Services\Account\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_second_lookup_is_read_from_the_cache(): void
    {
        $account = $this->createAccount();
        $accountService = $this->app->make(AccountService::class);
        $accountService->findById($account->getId());
        DB::table(Account::TABLE)->where(Account::ID_COLUMN, $account->getId())->update([Account::NAME_COLUMN => 'renamed']);

        $this->assertSame($account->getName(), $accountService->findById($account->getId())?->getName());
    }
}
