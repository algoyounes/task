<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileHydrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_found_by_username_carries_its_account(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');

        $profile = $this->app->make(ProfileService::class)->findByUsername('madison420ivy');

        $this->assertSame($account->getId(), $profile->getAccount()?->getId());
    }

    public function test_a_cached_profile_carries_its_account(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');
        $profileService = $this->app->make(ProfileService::class);
        $profileService->findByUsername('madison420ivy');

        $profile = $profileService->findByUsername('madison420ivy');

        $this->assertSame($account->getId(), $profile->getAccount()?->getId());
    }

    public function test_a_profile_found_by_username_carries_its_attempts(): void
    {
        $account = $this->createAccount();
        $profile = $this->createProfile($account, 'madison420ivy');

        foreach ([RefreshOutcome::RateLimited, RefreshOutcome::Succeeded] as $attempt => $outcome) {
            $this->app->make(RefreshAttemptService::class)->create([
                RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
                RefreshAttempt::ACCOUNT_ID_COLUMN => $account->getId(),
                RefreshAttempt::ATTEMPT_COLUMN => $attempt + 1,
                RefreshAttempt::OUTCOME_COLUMN => $outcome,
                RefreshAttempt::DURATION_MS_COLUMN => 10,
            ]);
        }

        $attempts = $this->app->make(ProfileService::class)->findByUsername('madison420ivy')?->getRefreshAttempts();

        $this->assertSame(
            [[RefreshOutcome::RateLimited, 'madison420ivy'], [RefreshOutcome::Succeeded, 'madison420ivy']],
            $attempts?->map(fn (RefreshAttempt $attempt) => [$attempt->getOutcome(), $attempt->getProfile()?->getUsername()])->all(),
        );
    }

    public function test_searched_profiles_carry_their_account(): void
    {
        $account = $this->createAccount();
        $this->createProfile($account, 'madison420ivy');

        $accountIds = $this->app->make(ProfileService::class)
            ->getByUsernameSearch('madison')
            ->map(fn (Profile $profile) => $profile->getAccount()?->getId());

        $this->assertSame([$account->getId()], $accountIds->all());
    }
}
