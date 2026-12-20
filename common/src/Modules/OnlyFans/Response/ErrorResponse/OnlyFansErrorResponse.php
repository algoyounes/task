<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Response\ErrorResponse;

class OnlyFansErrorResponse
{
    private const SIGNATURE_REJECTED_CODE = 401;

    public function __construct(private int $code, private ?string $message)
    {
    }

    public static function create(?array $body): ?self
    {
        $error = $body['error'] ?? null;

        return is_array($error) && is_int($error['code'] ?? null)
            ? new self($error['code'], is_string($error['message'] ?? null) ? $error['message'] : null)
            : null;
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function isSignatureRejected(): bool
    {
        return $this->code === self::SIGNATURE_REJECTED_CODE;
    }
}
