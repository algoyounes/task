<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\OnlyFans\Signing;

use FansApi\Common\Models\Account;
use FansApi\Common\Modules\OnlyFans\Signing\RequestSigner;
use Tests\TestCase;

class RequestSignerTest extends TestCase
{
    public function test_it_matches_a_signature_recorded_from_the_web_app(): void
    {
        $account = new Account([
            Account::BROWSER_ID_COLUMN => str_repeat('b', 40),
            Account::USER_AGENT_COLUMN => 'Mozilla/5.0',
        ]);

        $headers = $this->app->make(RequestSigner::class)
            ->headers($account, '/api2/v2/users/madison420ivy', 1797611321606);

        $this->assertSame('69844:0b2809996021df12b45bd18705c9185414a7d914:1a9:6b253f2b', $headers['sign']);
        $this->assertSame('1797611321606', $headers['time']);
    }
}
