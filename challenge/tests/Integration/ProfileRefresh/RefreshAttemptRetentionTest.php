<?php

declare(strict_types=1);

namespace Tests\Integration\ProfileRefresh;

use Carbon\CarbonImmutable;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefreshAttemptRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_attempts_older_than_thirty_days_are_pruned(): void
    {
        $profile = $this->createProfile($this->createAccount());
        $this->createAttempt($profile, CarbonImmutable::now()->subDays(31));
        $kept = $this->createAttempt($profile, CarbonImmutable::now()->subDays(29));

        $this->artisan('model:prune', ['--model' => [RefreshAttempt::class]])->assertSuccessful();

        $this->assertSame([$kept->getId()], RefreshAttempt::query()->get()->map(fn (RefreshAttempt $attempt) => $attempt->getId())->all());
    }

    private function createAttempt(Profile $profile, CarbonImmutable $createdAt): RefreshAttempt
    {
        return RefreshAttempt::query()->create([
            RefreshAttempt::PROFILE_ID_COLUMN => $profile->getId(),
            RefreshAttempt::ACCOUNT_ID_COLUMN => $profile->getAccountId(),
            RefreshAttempt::OUTCOME_COLUMN => RefreshOutcome::Succeeded,
            RefreshAttempt::DURATION_MS_COLUMN => 100,
            RefreshAttempt::CREATED_AT_COLUMN => $createdAt,
        ]);
    }
}
