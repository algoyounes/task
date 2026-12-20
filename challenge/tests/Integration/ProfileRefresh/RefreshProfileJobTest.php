<?php

declare(strict_types=1);

namespace Tests\Integration\ProfileRefresh;

use AlgoYounes\CircuitBreaker\Managers\CircuitManager;
use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Exceptions\RefreshFailedException;
use FansApi\Common\Jobs\RefreshProfileJob;
use FansApi\Common\Models\Account;
use FansApi\Common\Models\Profile;
use FansApi\Common\Models\RefreshAttempt;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RefreshProfileJobTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->createAccount('busy-account');
    }

    public function test_a_valid_response_completes_the_job(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);

        $job = $this->job();
        $this->handle($job);

        $job->assertNotFailed();
        $job->assertNotReleased();
        $this->assertSame(121000, Profile::query()->sole()->getLikes());
    }

    public function test_a_replay_after_the_write_is_stale(): void
    {
        Http::fake(['*' => Http::response(self::fixture('new-format'))]);

        $job = $this->job();
        $this->handle($job);
        $this->handle($job);

        $job->assertNotFailed();
        $profile = Profile::query()->sole();
        $this->assertSame(121000, $profile->getLikes());
        $this->assertSame(11, $profile->getRevision());
        $this->assertSame(
            [RefreshOutcome::Succeeded, RefreshOutcome::Stale],
            $this->app->make(RefreshAttemptService::class)->getByProfileId($profile->getId())
                ->map(fn (RefreshAttempt $attempt) => $attempt->getOutcome())->all(),
        );
    }

    public function test_a_rate_limit_releases_the_job_with_a_delay(): void
    {
        Http::fake(['*' => Http::response('', 429)]);

        $job = $this->job();
        $this->handle($job);

        $job->assertReleased();
        $job->assertNotFailed();
        $this->assertGreaterThan(0, $job->job->releaseDelay);
    }

    public function test_a_server_error_is_thrown_for_the_queue_backoff(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->expectException(RefreshFailedException::class);

        $this->handle($this->job());
    }

    public function test_a_server_error_fails_the_job_after_three_attempts(): void
    {
        Queue::connection('redis')->clear(RefreshProfileJob::QUEUE_NAME);
        Http::fake(['*' => Http::response('', 500)]);
        dispatch(new RefreshProfileJob($this->account->getId(), 'madison420ivy'))->onConnection('redis');

        for ($i = 0; $i < 4; $i++) {
            $this->artisan('queue:work', ['connection' => 'redis', '--once' => true, '--sleep' => 0, '--queue' => RefreshProfileJob::QUEUE_NAME]);
            $this->travel(1)->minutes();
        }

        Http::assertSentCount(3);
        $this->assertSame(1, DB::table('failed_jobs')->count());
    }

    #[DataProvider('permanentFailures')]
    public function test_a_permanent_failure_fails_the_job_without_a_retry(int $status, string $fixture): void
    {
        Http::fake(['*' => Http::response(self::fixture($fixture), $status)]);

        $job = $this->job();
        $this->handle($job);

        $job->assertFailed();
        $job->assertNotReleased();
    }

    public static function permanentFailures(): array
    {
        return [
            'invalid body' => [200, 'missing-likes'],
            'rejected signature' => [400, 'signature-rejected'],
            'unknown profile' => [404, 'unknown-profile'],
        ];
    }

    public function test_an_open_breaker_releases_the_job_without_a_request(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->app->make(CircuitManager::class)->run($this->key(), fn () => throw new RefreshFailedException(RefreshOutcome::RateLimited, '429'));
        }
        Http::fake();

        $job = $this->job();
        $this->handle($job);

        $job->assertReleased();
        Http::assertNothingSent();
    }

    public function test_a_full_account_funnel_releases_the_job_without_a_request(): void
    {
        Http::fake();
        $job = $this->job();
        $funnel = fn (callable $then) => $this->app->make(Factory::class)->connection()
            ->funnel($this->key())->limit(2)->releaseAfter(60)->block(0)->then($then);

        $funnel(fn () => $funnel(fn () => $this->handle($job)));

        $job->assertReleased();
        Http::assertNothingSent();
    }

    public function test_an_unexpected_error_releases_the_job(): void
    {
        $this->mock(ProfileRefresherContract::class)->allows('refresh')->andThrow(new RuntimeException('Connection refused'));

        $job = $this->job();
        $this->handle($job);

        $job->assertReleased();
        $job->assertNotFailed();
    }

    private function key(): string
    {
        return "onlyfans:account:{$this->account->getId()}";
    }

    private function job(): RefreshProfileJob
    {
        return (new RefreshProfileJob($this->account->getId(), 'madison420ivy'))->withFakeQueueInteractions();
    }

    private function handle(RefreshProfileJob $job): void
    {
        $this->app->call([$job, 'handle']);
    }
}
