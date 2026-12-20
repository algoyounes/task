<?php

declare(strict_types=1);

namespace FansApi\Common\Contracts;

use FansApi\Common\Enums\RefreshOutcome;
use FansApi\Common\Models\Account;

interface ProfileRefresherContract
{
    public function refresh(Account $account, string $username, ?string $jobId = null, int $attempt = 1): RefreshOutcome;
}
