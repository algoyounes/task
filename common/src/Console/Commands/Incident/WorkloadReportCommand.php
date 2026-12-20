<?php

declare(strict_types=1);

namespace FansApi\Common\Console\Commands\Incident;

use Carbon\CarbonImmutable;
use FansApi\Common\Services\Account\AccountService;
use FansApi\Common\Services\Profile\ProfileService;
use FansApi\Common\Services\RefreshAttempt\RefreshAttemptService;
use Illuminate\Console\Command;
use Illuminate\Redis\RedisManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Tests\FakeServices\OnlyFans\ScriptStore;

#[AsCommand(name: 'workload:report')]
class WorkloadReportCommand extends Command
{
    protected $signature = 'workload:report {--json : Print the report as JSON}';

    protected $description = 'Report the last workload run from the stored data and the upstream counters';

    private bool $json = false;

    public function __construct(
        private AccountService $accountService,
        private ProfileService $profileService,
        private RefreshAttemptService $refreshAttemptService,
        private RedisManager $redis,
        private ScriptStore $scriptStore,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    private function setOptions(): void
    {
        $this->json = (bool) $this->option('json');
    }

    public function handle(): int
    {
        $this->setOptions();

        $report = $this->report();
        $this->logReport($report);
        $this->json ? $this->line(json_encode($report, JSON_PRETTY_PRINT)) : $this->printReport($report);

        return self::SUCCESS;
    }

    private function logReport(array $report): void
    {
        $this->logger->info('workload report printed', [
            'command' => $this->getName(),
            'run' => $report['run'],
            'accounts' => array_map(fn (array $accountReport) => [
                'jobs_pushed' => $accountReport['jobs_pushed'],
                'jobs_queued' => $accountReport['jobs_queued'],
                'upstream_requests' => $accountReport['upstream_requests'],
                'successful_refreshes' => $accountReport['successful_refreshes'],
                'attempts_per_success' => $accountReport['attempts_per_success'],
                'empty_likes' => $accountReport['profiles']->getEmpty(),
                'attempts_by_outcome' => $accountReport['attempts_by_outcome'],
            ], $report['accounts']),
        ]);
    }

    private function printReport(array $report): void
    {
        $run = $report['run'];
        $this->line(sprintf(
            'Run %s, %ss, max oldest wait %ss, left in queue %s',
            $run['started_at'] ?? '-',
            $run['duration_s'] ?? '-',
            $run['max_oldest_wait_s'] ?? '-',
            $run['left_in_queue'] ?? '-',
        ));

        $this->table(
            [
                'Account', 'Jobs pushed', 'Jobs queued', 'Upstream requests', 'Successful refreshes', 'Attempts per success',
                'Rows', 'Usernames', 'Likes '.WorkloadRunCommand::LATEST_LIKES, 'Likes 0', 'Likes '.WorkloadRunCommand::STALE_LIKES,
                'Marked refreshed', 'Seconds to last refresh',
            ],
            array_map(fn (string $accountName, array $accountReport) => [
                $accountName,
                $accountReport['jobs_pushed'],
                $accountReport['jobs_queued'],
                $accountReport['upstream_requests'],
                $accountReport['successful_refreshes'],
                $accountReport['attempts_per_success'] ?? '-',
                $accountReport['profiles']->getRows(),
                $accountReport['profiles']->getUsernames(),
                $accountReport['profiles']->getLatest(),
                $accountReport['profiles']->getEmpty(),
                $accountReport['profiles']->getStale(),
                $accountReport['profiles']->getMarkedRefreshed(),
                $accountReport['profiles']->getSecondsToLastRefresh() ?? '-',
            ], array_keys($report['accounts']), $report['accounts']),
        );

        foreach ($report['accounts'] as $accountName => $accountReport) {
            $this->line("{$accountName} responses: ".json_encode($accountReport['requests_by_response']));
            $this->line("{$accountName} attempts: ".json_encode($accountReport['attempts_by_outcome']));
        }
    }

    private function report(): array
    {
        $run = json_decode((string) $this->redis->connection()->get(WorkloadRunCommand::LAST_RUN_KEY), true) ?? [];
        $since = CarbonImmutable::parse($run['started_at'] ?? 'now');
        $accountReports = [];

        foreach ($run['accounts'] ?? [] as $accountName => $accountId) {
            $requestsByResponse = $this->scriptStore->stats($this->accountService->findById($accountId)->getBrowserId());
            $upstreamRequests = array_sum($requestsByResponse);
            $summary = $this->profileService->summarizeAccount($accountId, WorkloadRunCommand::LATEST_LIKES, WorkloadRunCommand::STALE_LIKES, $since);
            $jobCounts = $run['jobs'][$accountName] ?? ['pushed' => 0, 'queued' => 0];

            $accountReports[$accountName] = [
                'jobs_pushed' => $jobCounts['pushed'],
                'jobs_queued' => $jobCounts['queued'],
                'attempts_by_outcome' => $this->refreshAttemptService->countByOutcome($accountId),
                'upstream_requests' => $upstreamRequests,
                'requests_by_response' => $requestsByResponse,
                'profiles' => $summary,
                'successful_refreshes' => $summary->getLatest(),
                'attempts_per_success' => $summary->getLatest() > 0 ? round($upstreamRequests / $summary->getLatest(), 2) : null,
            ];
        }

        return ['run' => $run, 'accounts' => $accountReports];
    }
}
