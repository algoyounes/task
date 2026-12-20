<?php

declare(strict_types=1);

namespace Tests\Integration\RefreshAttempt;

use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshAttemptCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_attempts_another_account_sent_for_its_profiles_are_deleted_with_the_account(): void
    {
        $owner = $this->createAccount();
        $profile = $this->createProfile($owner, 'madison420ivy');
        $this->app->make(RefreshAttemptService::class)->create([
            RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
            RefreshAttempt::ACCOUNT_ID_COLUMN => $this->createAccount('busy-account')->getId(),
            RefreshAttempt::ATTEMPT_COLUMN => 1,
            RefreshAttempt::OUTCOME_COLUMN => RefreshOutcome::Succeeded,
            RefreshAttempt::DURATION_MS_COLUMN => 10,
        ]);

        $this->app->make(RefreshAttemptService::class)->deleteByAccountId($owner->getId());
        $this->app->make(ProfileService::class)->deleteByAccountId($owner->getId());

        $this->assertSame(0, Profile::query()->count());
        $this->assertSame(0, RefreshAttempt::query()->count());
    }
}
