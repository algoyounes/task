<?php

declare(strict_types=1);

namespace FansApi\Common\DTO\Profile;

use Carbon\CarbonImmutable;
use JsonSerializable;

class AccountSummary implements JsonSerializable
{
    public function __construct(
        private int $rows,
        private int $usernames,
        private int $latest,
        private int $empty,
        private int $stale,
        private int $markedRefreshed,
        private ?int $secondsToLastRefresh,
    ) {
    }

    public static function createFromArray(array $row, CarbonImmutable $since): self
    {
        return new self(
            (int) $row['rows'],
            (int) $row['usernames'],
            (int) $row['latest'],
            (int) $row['empty'],
            (int) $row['stale'],
            (int) $row['marked_refreshed'],
            $row['last_refreshed_at'] === null ? null : (int) $since->diffInSeconds(CarbonImmutable::parse($row['last_refreshed_at'])),
        );
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    public function getUsernames(): int
    {
        return $this->usernames;
    }

    public function getLatest(): int
    {
        return $this->latest;
    }

    public function getEmpty(): int
    {
        return $this->empty;
    }

    public function getStale(): int
    {
        return $this->stale;
    }

    public function getMarkedRefreshed(): int
    {
        return $this->markedRefreshed;
    }

    public function getSecondsToLastRefresh(): ?int
    {
        return $this->secondsToLastRefresh;
    }

    /**
     * @return array<string, ?int>
     */
    public function jsonSerialize(): array
    {
        return [
            'rows' => $this->rows,
            'usernames' => $this->usernames,
            'latest' => $this->latest,
            'empty' => $this->empty,
            'stale' => $this->stale,
            'marked_refreshed' => $this->markedRefreshed,
            'seconds_to_last_refresh' => $this->secondsToLastRefresh,
        ];
    }
}
