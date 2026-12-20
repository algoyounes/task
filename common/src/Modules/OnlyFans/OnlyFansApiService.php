<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans;

use FansApi\Common\Modules\OnlyFans\Exceptions\ApiErrorResponseException;
use FansApi\Common\Modules\OnlyFans\Exceptions\InvalidResponseException;
use FansApi\Common\Modules\OnlyFans\Exceptions\RateLimitedException;
use FansApi\Common\Modules\OnlyFans\Exceptions\ServerConnectionException;
use FansApi\Common\Modules\OnlyFans\Exceptions\ServerErrorException;
use FansApi\Common\Modules\OnlyFans\Exceptions\SignatureRejectedException;
use FansApi\Common\Modules\OnlyFans\Response\ErrorResponse\OnlyFansErrorResponse;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

abstract class OnlyFansApiService
{
    public function __construct(
        private Factory $http,
        private Repository $config,
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    protected function get(string $path, array $headers): array
    {
        try {
            $response = $this->http
                ->baseUrl($this->config->get('common.services.onlyfans.base_url'))
                ->timeout($this->config->get('common.services.onlyfans.timeout'))
                ->withHeaders($headers)
                ->get($path);
        } catch (ConnectionException $exception) {
            throw new ServerConnectionException($exception->getMessage());
        }

        $this->assertStatusValid($response);

        $body = $response->json();
        is_array($body) || throw new InvalidResponseException('Body is not a JSON object', $response->status(), $response->body());

        return $body;
    }

    private function assertStatusValid(Response $response): void
    {
        $status = $response->status();

        match (true) {
            $status === HttpStatus::HTTP_TOO_MANY_REQUESTS => throw new RateLimitedException($status),
            $status >= HttpStatus::HTTP_INTERNAL_SERVER_ERROR => throw new ServerErrorException($status),
            $status >= HttpStatus::HTTP_BAD_REQUEST => $this->throwErrorResponse($response),
            $status !== HttpStatus::HTTP_OK => throw new InvalidResponseException('Unexpected status', $status, $response->body()),
            default => null,
        };
    }

    private function throwErrorResponse(Response $response): never
    {
        $error = OnlyFansErrorResponse::create($response->json());

        if ($response->status() === HttpStatus::HTTP_BAD_REQUEST && $error?->isSignatureRejected()) {
            throw new SignatureRejectedException($response->status());
        }

        throw new ApiErrorResponseException($response->status(), $error?->getMessage());
    }
}
