<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans;

use FansApi\Common\Models\Account;
use FansApi\Common\Modules\OnlyFans\Response\ProfileResponse;
use FansApi\Common\Modules\OnlyFans\Signing\RequestSigner;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\Factory;

class OnlyFansProfileApiService extends OnlyFansApiService
{
    public const GET_PROFILE_ENDPOINT = '/api2/v2/users/%s';

    public function __construct(
        Factory $http,
        Repository $config,
        private RequestSigner $requestSigner,
    ) {
        parent::__construct($http, $config);
    }

    public function getProfile(Account $account, string $username): ProfileResponse
    {
        $path = sprintf(self::GET_PROFILE_ENDPOINT, $username);
        $requestedAtMs = (int) floor(microtime(true) * 1000);

        return ProfileResponse::createFromArray(
            $this->get($path, $this->requestSigner->headers($account, $path, $requestedAtMs)),
            $requestedAtMs,
        );
    }
}
