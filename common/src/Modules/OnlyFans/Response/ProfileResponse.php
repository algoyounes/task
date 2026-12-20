<?php

declare(strict_types=1);

namespace FansApi\Common\Modules\OnlyFans\Response;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use FansApi\Common\Modules\OnlyFans\Exceptions\InvalidResponseException;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

class ProfileResponse
{
    public const FIELDS = [
        'name' => 'string',
        'username' => 'string',
        'avatar' => 'string',
        'postsCount' => 'count',
        'photosCount' => 'count',
        'videosCount' => 'count',
        'favoritedCount' => 'count',
        'subscribersCount' => 'count',
        'isVerified' => 'bool',
        'joinDate' => 'date',
    ];

    private const LIKES_PATHS = ['profile.likes', 'likes', 'favoritedCount'];

    public function __construct(
        private int $likes,
        private int $revision,
        private array $payload,
    ) {
    }

    public static function createFromArray(array $body, int $requestedAtMs): self
    {
        $likes = self::likes($body);
        $likes === null && self::invalid('Likes are missing', $body);
        (is_int($likes) && $likes >= 0) || self::invalid('Likes are not a non-negative integer', $body);

        $revision = $body['revision'] ?? $requestedAtMs;
        (is_int($revision) && $revision > 0) || self::invalid('Revision is not a positive integer', $body);

        return new self($likes, $revision, array_filter(
            $body,
            fn (mixed $value, string|int $key) => ! isset(self::FIELDS[$key]) || self::valid($value, self::FIELDS[$key]),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    public function getLikes(): int
    {
        return $this->likes;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getName(): ?string
    {
        return $this->payload['name'] ?? null;
    }

    public function getUsername(): ?string
    {
        return $this->payload['username'] ?? null;
    }

    public function getAvatar(): ?string
    {
        return $this->payload['avatar'] ?? null;
    }

    public function getPostsCount(): ?int
    {
        return $this->payload['postsCount'] ?? null;
    }

    public function getPhotosCount(): ?int
    {
        return $this->payload['photosCount'] ?? null;
    }

    public function getVideosCount(): ?int
    {
        return $this->payload['videosCount'] ?? null;
    }

    public function getFavoritedCount(): ?int
    {
        return $this->payload['favoritedCount'] ?? null;
    }

    public function getSubscribersCount(): ?int
    {
        return $this->payload['subscribersCount'] ?? null;
    }

    public function isVerified(): ?bool
    {
        return $this->payload['isVerified'] ?? null;
    }

    public function getJoinDate(): ?CarbonImmutable
    {
        return isset($this->payload['joinDate']) ? CarbonImmutable::parse($this->payload['joinDate']) : null;
    }

    private static function likes(array $body): mixed
    {
        foreach (self::LIKES_PATHS as $path) {
            $value = data_get($body, $path);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private static function valid(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'count' => is_int($value) && $value >= 0,
            'bool' => is_bool($value),
            'date' => is_string($value) && DateTimeImmutable::createFromFormat(DATE_ATOM, $value) !== false,
        };
    }

    private static function invalid(string $message, array $body): never
    {
        throw new InvalidResponseException($message, HttpStatus::HTTP_OK, json_encode($body));
    }
}
