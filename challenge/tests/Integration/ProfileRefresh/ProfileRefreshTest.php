<?php

declare(strict_types=1);

namespace Tests\Integration\ProfileRefresh;

use Carbon\CarbonImmutable;
use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProfileRefreshTest extends TestCase
{
    use RefreshDatabase;

    private const USERNAME = 'madison420ivy';

    private Account $account;

    private CarbonImmutable $lastRefresh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastRefresh = CarbonImmutable::parse('2026-12-01 10:00:00');
        $this->account = $this->createAccount();
        $this->createProfile($this->account, self::USERNAME, [
            Profile::LIKES_COLUMN => 120000,
            Profile::LAST_REFRESHED_AT_COLUMN => $this->lastRefresh,
        ]);
    }

    public function test_old_format_is_accepted(): void
    {
        Http::fake(['*' => Http::response(self::fixture('old-format'))]);

        $this->assertSame(RefreshOutcome::Succeeded, $this->refresh());
        $this->assertSame(120000, $this->profile()->getLikes());
    }

    public function test_new_format_is_accepted(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);

        $this->assertSame(RefreshOutcome::Succeeded, $this->refresh());
        $this->assertSame(121000, $this->profile()->getLikes());
    }

    public function test_real_onlyfans_profile_is_accepted(): void
    {
        Http::fake(['*' => Http::response(self::fixture('real-profile'))]);

        $this->assertSame(RefreshOutcome::Succeeded, $this->refresh());
        $this->assertSame(617374, $this->profile()->getLikes());
        $this->assertSame(5140520, $this->profile()->getPayload()['id']);
    }

    public function test_explicit_zero_likes_is_valid(): void
    {
        Http::fake(['*' => Http::response(self::fixture('zero-likes'))]);

        $this->assertSame(RefreshOutcome::Succeeded, $this->refresh());
        $this->assertSame(0, $this->profile()->getLikes());
    }

    #[DataProvider('failures')]
    public function test_a_failure_keeps_the_last_valid_profile(callable $response, RefreshOutcome $outcome): void
    {
        Http::fake(['*' => $response]);

        CarbonImmutable::setTestNow('2026-12-19 12:00:00');

        $this->assertSame($outcome, $this->refresh());
        $this->assertSame(120000, $this->profile()->getLikes());
        $this->assertTrue($this->lastRefresh->equalTo($this->profile()->getLastRefreshedAt()));
        $this->assertTrue(CarbonImmutable::now()->equalTo($this->profile()->getLastAttemptAt()));
        $this->assertTrue(CarbonImmutable::now()->equalTo($this->profile()->getLastFailureAt()));
        $this->assertSame($outcome, $this->profile()->getLastFailureOutcome());
    }

    #[DataProvider('failures')]
    public function test_the_logs_carry_no_signing_secrets(callable $response, RefreshOutcome $outcome): void
    {
        $logged = '';
        Log::listen(function (MessageLogged $message) use (&$logged) {
            $logged .= $message->message.json_encode($message->context);
        });
        Http::fake(['*' => $response]);

        $this->assertSame($outcome, $this->refresh());

        $secrets = [
            $this->account->getBrowserId(),
            ...Arr::only(config('common.services.onlyfans'), ['app_token', 'static_param', 'sign_start', 'sign_end']),
        ];

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }

    public static function failures(): array
    {
        return [
            'rate limit without retry-after' => [fn () => Http::response('', 429), RefreshOutcome::RateLimited],
            'server error with an empty body' => [fn () => Http::response('', 500), RefreshOutcome::TemporaryError],
            'timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out'), RefreshOutcome::TemporaryError],
            'missing likes' => [fn () => Http::response(self::fixture('missing-likes')), RefreshOutcome::InvalidResponse],
            'negative likes' => [fn () => Http::response(self::fixture('negative-likes')), RefreshOutcome::InvalidResponse],
            'non-numeric likes' => [fn () => Http::response(self::fixture('string-likes')), RefreshOutcome::InvalidResponse],
            'rejected signature' => [fn () => Http::response(self::fixture('signature-rejected'), 400), RefreshOutcome::SignatureRejected],
            'unknown profile' => [fn () => Http::response(self::fixture('unknown-profile'), 404), RefreshOutcome::PermanentError],
        ];
    }

    public function test_an_unknown_new_username_leaves_no_profile_row(): void
    {
        Http::fake(['*' => Http::response(self::fixture('unknown-profile'), 404)]);

        $this->assertSame(RefreshOutcome::PermanentError, $this->refresh('no-such-creator'));
        $this->assertFalse(Profile::query()->where(Profile::USERNAME_COLUMN, 'no-such-creator')->exists());
    }

    public function test_a_failed_attempt_insert_rolls_back_the_profile_update(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);
        RefreshAttempt::creating(fn () => throw new RuntimeException('Attempt insert failed'));

        $this->assertThrows(fn () => $this->refresh(), RuntimeException::class);

        $this->assertSame(120000, $this->profile()->getLikes());
    }

    public function test_concurrent_jobs_do_not_create_duplicate_profiles(): void
    {
        $inner = false;

        Http::fake(function () use (&$inner) {
            if (! $inner) {
                $inner = true;
                $this->refresh('new-creator');
            }

            return Http::response(self::fixture('new-format'));
        });

        $this->refresh('new-creator');

        $this->assertSame(1, Profile::query()->where(Profile::USERNAME_COLUMN, 'new-creator')->count());
    }

    public function test_a_profile_inserted_between_the_lookup_and_the_insert_is_reused(): void
    {
        $inserted = false;
        DB::listen(function (QueryExecuted $query) use (&$inserted) {
            if (! $inserted && str_starts_with($query->sql, 'select') && in_array('new-creator', $query->bindings, true)) {
                $inserted = true;
                $this->createProfile($this->account, 'new-creator');
            }
        });
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);

        $this->assertSame(RefreshOutcome::Succeeded, $this->refresh('new-creator'));
        $this->assertSame(121000, Profile::query()->where(Profile::USERNAME_COLUMN, 'new-creator')->sole()->getLikes());
    }

    public function test_an_older_revision_arriving_last_does_not_overwrite_newer_data(): void
    {
        $inner = false;

        Http::fake(function () use (&$inner) {
            if ($inner) {
                return Http::response(self::fixture('new-format'));
            }

            $inner = true;
            $this->refresh();

            return Http::response(self::fixture('old-format'));
        });

        $this->refresh();

        $this->assertSame(121000, $this->profile()->getLikes());
    }

    public function test_each_attempt_is_recorded_with_a_sample_of_an_invalid_body(): void
    {
        Http::fakeSequence()
            ->push(self::fixture('missing-likes'))
            ->push(self::fixture('new-format'))
            ->push(self::fixture('new-format'));

        $this->refresh();
        $this->refresh();
        $this->refresh();

        $attempts = $this->app->make(RefreshAttemptService::class)->getByProfileId($this->profile()->getId());

        $this->assertSame(
            [RefreshOutcome::InvalidResponse, RefreshOutcome::Succeeded, RefreshOutcome::Stale],
            $attempts->map(fn (RefreshAttempt $attempt) => $attempt->getOutcome())->all(),
        );
        $this->assertSame('{"profile":[],"revision":12}', $attempts[0]->getResponseSample());
        $this->assertSame(11, $attempts[1]->getRevision());
        $this->assertSame(RefreshOutcome::InvalidResponse, $this->profile()->getLastFailureOutcome());
    }

    #[DataProvider('intervals')]
    public function test_the_next_refresh_depends_on_the_likes(int $likes, int $hours): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        Http::fake(['*' => Http::response(['profile' => ['likes' => $likes], 'revision' => 11])]);

        $this->refresh();

        $this->assertTrue(CarbonImmutable::now()->addHours($hours)->equalTo($this->profile()->getNextRefreshAt()));
    }

    public static function intervals(): array
    {
        return [
            'more than 100000 likes' => [100001, 24],
            'exactly 100000 likes' => [100000, 72],
            'zero likes' => [0, 72],
        ];
    }

    #[DataProvider('failureCooldowns')]
    public function test_a_failure_moves_the_next_refresh_by_its_class(callable $response, int $minutes): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        Http::fake(['*' => $response]);

        $this->refresh();

        $this->assertTrue(CarbonImmutable::now()->addMinutes($minutes)->equalTo($this->profile()->getNextRefreshAt()));
        $this->assertSame(120000, $this->profile()->getLikes());
    }

    public static function failureCooldowns(): array
    {
        return [
            'rate limit waits 15 minutes' => [fn () => Http::response('', 429), 15],
            'server error waits 15 minutes' => [fn () => Http::response('', 500), 15],
            'invalid body waits the normal 24 hours' => [fn () => Http::response(self::fixture('missing-likes')), 24 * 60],
            'unknown profile waits the normal 24 hours' => [fn () => Http::response(self::fixture('unknown-profile'), 404), 24 * 60],
        ];
    }

    public function test_a_permanent_failure_without_stored_likes_waits_72_hours(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->createProfile($this->account, 'ada_lovelace');
        Http::fake(['*' => Http::response(self::fixture('missing-likes'))]);

        $this->refresh('ada_lovelace');

        $profile = Profile::query()->where(Profile::USERNAME_COLUMN, 'ada_lovelace')->sole();
        $this->assertTrue(CarbonImmutable::now()->addHours(72)->equalTo($profile->getNextRefreshAt()));
    }

    private function refresh(string $username = self::USERNAME): RefreshOutcome
    {
        return $this->app->make(ProfileRefresherContract::class)->refresh($this->account, $username);
    }

    private function profile(): Profile
    {
        return Profile::query()->where(Profile::USERNAME_COLUMN, self::USERNAME)->sole();
    }
}
