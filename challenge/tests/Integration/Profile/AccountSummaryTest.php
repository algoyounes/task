<?php

declare(strict_types=1);

namespace Tests\Integration\Profile;

use Carbon\CarbonImmutable;
use FansApi\Common\Models\Profile;
use FansApi\Common\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_account_summary_counts_the_stored_likes(): void
    {
        $since = CarbonImmutable::parse('2026-12-19 12:00:00');
        $account = $this->createAccount();
        $this->createProfile($account, 'ada_lovelace', [Profile::LIKES_COLUMN => 121000, Profile::LAST_REFRESHED_AT_COLUMN => $since->addSeconds(4)]);
        $this->createProfile($account, 'grace_hopper', [Profile::LIKES_COLUMN => 0, Profile::LAST_REFRESHED_AT_COLUMN => $since->addSeconds(9)]);
        $this->createProfile($account, 'alan_turing', [Profile::LIKES_COLUMN => 120000, Profile::LAST_REFRESHED_AT_COLUMN => $since->subDay()]);

        $summary = $this->app->make(ProfileService::class)->summarizeAccount($account->getId(), 121000, 120000, $since);

        $this->assertSame(
            ['rows' => 3, 'usernames' => 3, 'latest' => 1, 'empty' => 1, 'stale' => 1, 'marked_refreshed' => 2, 'seconds_to_last_refresh' => 9],
            [
                'rows' => $summary->getRows(),
                'usernames' => $summary->getUsernames(),
                'latest' => $summary->getLatest(),
                'empty' => $summary->getEmpty(),
                'stale' => $summary->getStale(),
                'marked_refreshed' => $summary->getMarkedRefreshed(),
                'seconds_to_last_refresh' => $summary->getSecondsToLastRefresh(),
            ],
        );
    }
}
