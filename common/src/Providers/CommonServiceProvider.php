<?php

declare(strict_types=1);

namespace FansApi\Common\Providers;

use FansApi\Common\Console\Commands\Incident\WorkloadCrashCommand;
use FansApi\Common\Console\Commands\Incident\WorkloadLoadCommand;
use FansApi\Common\Console\Commands\Incident\WorkloadReportCommand;
use FansApi\Common\Console\Commands\Incident\WorkloadRunCommand;
use FansApi\Common\Console\Commands\SyncProfilesCommand;
use FansApi\Common\Contracts\ProfileRefresherContract;
use FansApi\Common\Domain\Services\ProfileRefresh\ProfileRefreshService;
use Illuminate\Support\ServiceProvider;

class CommonServiceProvider extends ServiceProvider
{
    private array $providers = [
        ConfigServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }

        $this->app->bind(ProfileRefresherContract::class, ProfileRefreshService::class);
    }

    public function boot(): void
    {
        $this->app->runningInConsole() && $this->commands([
            SyncProfilesCommand::class,
            WorkloadRunCommand::class,
            WorkloadReportCommand::class,
            WorkloadCrashCommand::class,
            WorkloadLoadCommand::class,
        ]);
    }
}
