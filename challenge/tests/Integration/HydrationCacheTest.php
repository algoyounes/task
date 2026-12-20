<?php

declare(strict_types=1);

namespace Tests\Integration;

use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\Account\AccountService;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HydrationCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profiles_of_an_account_are_read_from_the_cache(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');
        $accountService = $this->app->make(AccountService::class);
        $accountService->findById($account->getId());
        DB::table(Profile::TABLE)->update([Profile::USERNAME_COLUMN => 'renamed']);

        $this->assertSame(['madison420ivy'], $this->usernames($accountService->findById($account->getId())?->getProfiles()->all()));
    }

    public function test_a_new_profile_clears_the_cached_profiles_of_its_account(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');
        $accountService = $this->app->make(AccountService::class);
        $accountService->findById($account->getId());
        $this->app->make(ProfileService::class)->create([Profile::ACCOUNT_ID_COLUMN => $account->getId(), Profile::USERNAME_COLUMN => 'ada_lovelace']);

        $this->assertSame(['madison420ivy', 'ada_lovelace'], $this->usernames($accountService->findById($account->getId())?->getProfiles()->all()));
    }

    public function test_the_attempts_of_a_profile_are_read_from_the_cache(): void
    {
        $account = $this->createAccount();
        $profile = $this->createProfile($account, 'madison420ivy');
        $this->createAttempt($profile, RefreshOutcome::Succeeded);
        $profileService = $this->app->make(ProfileService::class);
        $profileService->findByUsername('madison420ivy');
        DB::table(RefreshAttempt::TABLE)->delete();

        $this->assertCount(1, $profileService->findByUsername('madison420ivy')?->getRefreshAttempts());
    }

    public function test_a_new_attempt_clears_the_cached_attempts_of_its_profile(): void
    {
        $account = $this->createAccount();
        $profile = $this->createProfile($account, 'madison420ivy');
        $this->createAttempt($profile, RefreshOutcome::RateLimited);
        $profileService = $this->app->make(ProfileService::class);
        $profileService->findByUsername('madison420ivy');
        $this->createAttempt($profile, RefreshOutcome::Succeeded);

        $this->assertCount(2, $profileService->findByUsername('madison420ivy')?->getRefreshAttempts());
    }

    private function createAttempt(Profile $profile, RefreshOutcome $outcome): void
    {
        $this->app->make(RefreshAttemptService::class)->create([
            RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
            RefreshAttempt::ACCOUNT_ID_COLUMN => $profile->getAccountId(),
            RefreshAttempt::ATTEMPT_COLUMN => 1,
            RefreshAttempt::OUTCOME_COLUMN => $outcome,
            RefreshAttempt::DURATION_MS_COLUMN => 10,
        ]);
    }

    /**
     * @param array<int, Profile>|null $profiles
     * @return array<int, string>
     */
    private function usernames(?array $profiles): array
    {
        return array_map(fn (Profile $profile) => $profile->getUsername(), $profiles ?? []);
    }
}
