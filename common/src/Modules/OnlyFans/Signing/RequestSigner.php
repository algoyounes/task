<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Signing;

use FansApi\Common\Models\Account;
use Illuminate\Contracts\Config\Repository;

class RequestSigner
{
    public function __construct(private Repository $config)
    {
    }

    /**
     * @return array<string, string>
     */
    public function headers(Account $account, string $path, int $time): array
    {
        $config = $this->config->get('common.services.onlyfans');
        $hash = sha1(implode("\n", [$config['static_param'], $time, $path, 0]));
        $checksum = array_sum(array_map(fn (int $i) => ord($hash[$i]), $config['checksum_indexes']));

        return [
            'accept' => 'application/json, text/plain, */*',
            'app-token' => $config['app_token'],
            'sign' => implode(':', [$config['sign_start'], $hash, dechex($checksum + $config['checksum_constant']), $config['sign_end']]),
            'time' => (string) $time,
            'user-agent' => $account->getUserAgent(),
            'x-bc' => $account->getBrowserId(),
        ];
    }
}
