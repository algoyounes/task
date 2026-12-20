<?php

declare(strict_types=1);

namespace Tests\Integration\Account;

use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Account\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountHydrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_account_found_by_id_carries_its_profiles(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');
        $this->createProfile($account, 'ada_lovelace');
        $this->createProfile($this->createAccount('busy-account'), 'grace_hopper');

        $profiles = $this->app->make(AccountService::class)->findById($account->getId())?->getProfiles();

        $this->assertEqualsCanonicalizing(['madison420ivy', 'ada_lovelace'], $profiles?->map(fn (Profile $profile) => $profile->getUsername())->all());
        $this->assertSame([$account->getId()], $profiles?->map(fn (Profile $profile) => $profile->getAccount()?->getId())->unique()->values()->all());
    }
}
