<?php

declare(strict_types=1);

use FansApi\Common\Models\RefreshAttempt;
use Illuminate\Support\Facades\Schedule;

Schedule::command('profiles:sync', ['--limit' => config('common.services.onlyfans.sync_limit')])->everyMinute()->withoutOverlapping(10);
Schedule::command('model:prune', ['--model' => [RefreshAttempt::class]])->daily();
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily();
