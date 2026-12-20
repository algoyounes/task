<?php

declare(strict_types=1);

namespace Tests\Integration\ProfileRefresh;

use Carbon\CarbonImmutable;
use FansApi\Common\Jobs\RefreshProfileJob;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SyncProfilesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_profiles_are_queued_once_and_pending_ones_are_skipped(): void
    {
        Queue::fake();
        $account = $this->createAccount();
        $this->createProfile($account, 'never-refreshed');
        $this->createProfile($account, 'due', [Profile::NEXT_REFRESH_AT_COLUMN => CarbonImmutable::now()->subMinute()]);
        $this->createProfile($account, 'not-due', [Profile::NEXT_REFRESH_AT_COLUMN => CarbonImmutable::now()->addHour()]);

        $this->artisan('profiles:sync')->expectsOutputToContain('Queued 2 profiles, skipped 0 with a pending job')->assertSuccessful();
        $this->artisan('profiles:sync')->expectsOutputToContain('Queued 0 profiles, skipped 2 with a pending job')->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, 2);
    }

    public function test_the_limit_option_caps_the_jobs_queued_in_one_run(): void
    {
        Queue::fake();
        $account = $this->createAccount();
        $this->createProfile($account, 'first');
        $this->createProfile($account, 'second');
        $this->createProfile($account, 'third');

        $this->artisan('profiles:sync', ['--limit' => 2])->expectsOutputToContain('Queued 2 profiles, skipped 0')->assertSuccessful();
        $this->artisan('profiles:sync', ['--limit' => 2])->expectsOutputToContain('Queued 1 profile, skipped 2')->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, 3);
    }

    public function test_the_profile_due_the_longest_is_queued_first(): void
    {
        Queue::fake();
        $account = $this->createAccount();
        $this->createProfile($account, 'due-a-minute-ago', [Profile::NEXT_REFRESH_AT_COLUMN => CarbonImmutable::now()->subMinute()]);
        $this->createProfile($account, 'due-an-hour-ago', [Profile::NEXT_REFRESH_AT_COLUMN => CarbonImmutable::now()->subHour()]);

        $this->artisan('profiles:sync', ['--limit' => 1])->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, fn (RefreshProfileJob $job) => $job->uniqueId() === 'due-an-hour-ago');
    }

    public function test_the_account_option_narrows_the_run_to_one_account(): void
    {
        Queue::fake();
        $this->createProfile($this->createAccount(), 'steady-creator');
        $busy = $this->createAccount('busy-account');
        $this->createProfile($busy, 'busy-creator');

        $this->artisan('profiles:sync', ['--account' => $busy->getId()])
            ->expectsOutputToContain('Queued 1 profile, skipped 0')
            ->assertSuccessful();
    }

    public function test_a_new_username_is_queued_for_a_new_account_with_a_random_browser_id(): void
    {
        Queue::fake();

        $this->artisan('profiles:sync', ['--username' => 'madison420ivy'])
            ->expectsOutputToContain('madison420ivy queued for account')
            ->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, 1);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', Account::query()->sole()->getBrowserId());
    }

    public function test_a_given_username_is_queued_before_it_is_due(): void
    {
        Queue::fake();
        $account = $this->createAccount();
        $this->createProfile($account, 'ada_lovelace', [Profile::NEXT_REFRESH_AT_COLUMN => CarbonImmutable::now()->addDay()]);

        $this->artisan('profiles:sync', ['--username' => 'ada_lovelace', '--account' => $account->getId()])->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, fn (RefreshProfileJob $job) => $job->uniqueId() === 'ada_lovelace');
    }

    public function test_a_bad_username_is_rejected_before_any_account_or_request(): void
    {
        Queue::fake();

        $this->artisan('profiles:sync', ['--username' => '../admin', '--now' => true])
            ->expectsOutputToContain('username')
            ->assertFailed();

        Queue::assertNothingPushed();
        $this->assertSame(0, Account::query()->count());
    }

    public function test_the_now_option_refreshes_in_process_with_the_given_account_and_prints_the_result(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);
        $account = $this->createAccount();

        $this->artisan('profiles:sync', ['--username' => 'madison420ivy', '--account' => $account->getId(), '--now' => true])
            ->expectsOutputToContain('madison420ivy refreshed')
            ->expectsOutputToContain('121,000')
            ->expectsOutputToContain('Next refresh')
            ->assertSuccessful();

        $this->assertSame(1, Account::query()->count());
    }

    public function test_a_failed_refresh_now_prints_the_failure_and_exits_with_an_error(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->artisan('profiles:sync', ['--username' => 'madison420ivy', '--now' => true])
            ->expectsOutputToContain('madison420ivy not refreshed')
            ->expectsOutputToContain('temporary_error')
            ->assertFailed();
    }

    public function test_a_refresh_now_keeps_the_unique_lock_of_a_queued_refresh(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);
        $lock = new UniqueLock($this->app->make(Repository::class));
        $lock->acquire(new RefreshProfileJob(1, 'madison420ivy'));

        $this->artisan('profiles:sync', ['--username' => 'madison420ivy', '--now' => true])->assertSuccessful();

        $this->assertFalse($lock->acquire(new RefreshProfileJob(1, 'madison420ivy')));
    }
}
