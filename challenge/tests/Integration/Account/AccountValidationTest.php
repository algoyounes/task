<?php

declare(strict_types=1);

namespace Tests\Integration\Account;

use FansApi\Common\Models\Account;
use FansApi\Common\Services\Account\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_account_with_a_bad_browser_id_is_not_created(): void
    {
        $this->expectException(ValidationException::class);

        $this->app->make(AccountService::class)->create([
            Account::NAME_COLUMN => 'steady-account',
            Account::BROWSER_ID_COLUMN => 'not-hex',
            Account::USER_AGENT_COLUMN => 'Mozilla/5.0',
        ]);
    }
}
