<?php

declare(strict_types=1);

namespace Tests;

use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected static function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__."/Fixtures/upstream/{$name}.json"), true);
    }

    protected function createAccount(string $name = 'steady-account'): Account
    {
        return Account::query()->create([
            Account::NAME_COLUMN => $name,
            Account::BROWSER_ID_COLUMN => sha1($name),
            Account::USER_AGENT_COLUMN => 'Mozilla/5.0',
        ]);
    }

    protected function createProfile(Account $account, string $username = 'madison420ivy', array $attributes = []): Profile
    {
        return Profile::query()->create([
            Profile::ACCOUNT_ID_COLUMN => $account->getId(),
            Profile::USERNAME_COLUMN => $username,
            ...$attributes,
        ]);
    }
}
