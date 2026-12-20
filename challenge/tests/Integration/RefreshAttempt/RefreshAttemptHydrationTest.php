<?php

declare(strict_types=1);

namespace Tests\Integration\RefreshAttempt;

use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshAttemptHydrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_attempts_of_a_profile_carry_their_profile_and_account(): void
    {
        $account = $this->createAccount();
        $profile = $this->createProfile($account, 'madison420ivy');
        $refreshAttemptService = $this->app->make(RefreshAttemptService::class);

        foreach ([1, 2] as $attempt) {
            $refreshAttemptService->create([
                RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
                RefreshAttempt::ACCOUNT_ID_COLUMN => $account->getId(),
                RefreshAttempt::ATTEMPT_COLUMN => $attempt,
                RefreshAttempt::OUTCOME_COLUMN => RefreshOutcome::Succeeded,
                RefreshAttempt::DURATION_MS_COLUMN => 10,
            ]);
        }

        $attempts = $refreshAttemptService->getByProfileId($profile->getId());

        $this->assertSame(
            [['madison420ivy', $account->getId()], ['madison420ivy', $account->getId()]],
            $attempts->map(fn (RefreshAttempt $attempt) => [$attempt->getProfile()?->getUsername(), $attempt->getAccount()?->getId()])->all(),
        );
    }

    public function test_an_attempt_sent_by_another_account_carries_that_account(): void
    {
        $owner = $this->createAccount();
        $sender = $this->createAccount('busy-account');
        $profile = $this->createProfile($owner, 'madison420ivy');
        $refreshAttemptService = $this->app->make(RefreshAttemptService::class);
        $refreshAttemptService->create([
            RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
            RefreshAttempt::ACCOUNT_ID_COLUMN => $sender->getId(),
            RefreshAttempt::ATTEMPT_COLUMN => 1,
            RefreshAttempt::OUTCOME_COLUMN => RefreshOutcome::Succeeded,
            RefreshAttempt::DURATION_MS_COLUMN => 10,
        ]);

        $attempt = $refreshAttemptService->getByProfileId($profile->getId())->sole();

        $this->assertSame($sender->getId(), $attempt->getAccount()?->getId());
    }
}
