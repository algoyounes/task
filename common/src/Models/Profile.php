<?php

declare(strict_types=1);

namespace FansApi\Common\Models;

use Carbon\CarbonImmutable;
use FansApi\Common\Enums\RefreshOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Laravel\Scout\Searchable;

class Profile extends Model
{
    use Searchable;

    public const TABLE = 'profiles';
    public const ID_COLUMN = 'id';
    public const ACCOUNT_ID_COLUMN = 'account_id';
    public const USERNAME_COLUMN = 'username';
    public const LIKES_COLUMN = 'likes';
    public const REVISION_COLUMN = 'revision';
    public const PAYLOAD_COLUMN = 'payload';
    public const LAST_ATTEMPT_AT_COLUMN = 'last_attempt_at';
    public const LAST_REFRESHED_AT_COLUMN = 'last_refreshed_at';
    public const LAST_FAILURE_AT_COLUMN = 'last_failure_at';
    public const LAST_FAILURE_OUTCOME_COLUMN = 'last_failure_outcome';
    public const LAST_FAILURE_STATUS_COLUMN = 'last_failure_status';
    public const NEXT_REFRESH_AT_COLUMN = 'next_refresh_at';
    public const CREATED_AT_COLUMN = 'created_at';
    public const UPDATED_AT_COLUMN = 'updated_at';

    protected $table = self::TABLE;

    protected $guarded = [];

    private ?Account $account = null;

    /** @var Collection<int, RefreshAttempt>|null */
    private ?Collection $refreshAttempts = null;

    protected $casts = [
        self::ACCOUNT_ID_COLUMN => 'integer',
        self::LIKES_COLUMN => 'integer',
        self::REVISION_COLUMN => 'integer',
        self::PAYLOAD_COLUMN => 'array',
        self::LAST_ATTEMPT_AT_COLUMN => 'immutable_datetime',
        self::LAST_REFRESHED_AT_COLUMN => 'immutable_datetime',
        self::LAST_FAILURE_AT_COLUMN => 'immutable_datetime',
        self::LAST_FAILURE_OUTCOME_COLUMN => RefreshOutcome::class,
        self::LAST_FAILURE_STATUS_COLUMN => 'integer',
        self::NEXT_REFRESH_AT_COLUMN => 'immutable_datetime',
    ];

    public function getId(): int
    {
        return $this->getAttribute(self::ID_COLUMN);
    }

    public function getAccountId(): int
    {
        return $this->getAttribute(self::ACCOUNT_ID_COLUMN);
    }

    public function getAccount(): ?Account
    {
        return $this->account;
    }

    public function setAccount(Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    /**
     * @return Collection<int, RefreshAttempt>
     */
    public function getRefreshAttempts(): Collection
    {
        return $this->refreshAttempts ?? new Collection();
    }

    /**
     * @param Collection<int, RefreshAttempt> $refreshAttempts
     */
    public function setRefreshAttempts(Collection $refreshAttempts): self
    {
        $this->refreshAttempts = $refreshAttempts;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->getAttribute(self::USERNAME_COLUMN);
    }

    public function getLikes(): ?int
    {
        return $this->getAttribute(self::LIKES_COLUMN);
    }

    public function getPayload(): ?array
    {
        return $this->getAttribute(self::PAYLOAD_COLUMN);
    }

    public function getLastRefreshedAt(): ?CarbonImmutable
    {
        return $this->getAttribute(self::LAST_REFRESHED_AT_COLUMN);
    }

    public function getRevision(): int
    {
        return $this->getAttribute(self::REVISION_COLUMN);
    }

    public function getLastAttemptAt(): ?CarbonImmutable
    {
        return $this->getAttribute(self::LAST_ATTEMPT_AT_COLUMN);
    }

    public function getLastFailureAt(): ?CarbonImmutable
    {
        return $this->getAttribute(self::LAST_FAILURE_AT_COLUMN);
    }

    public function getLastFailureOutcome(): ?RefreshOutcome
    {
        return $this->getAttribute(self::LAST_FAILURE_OUTCOME_COLUMN);
    }

    public function getLastFailureStatus(): ?int
    {
        return $this->getAttribute(self::LAST_FAILURE_STATUS_COLUMN);
    }

    public function getNextRefreshAt(): ?CarbonImmutable
    {
        return $this->getAttribute(self::NEXT_REFRESH_AT_COLUMN);
    }

    /**
     * @return array<string, ?string>
     */
    public function toSearchableArray(): array
    {
        return $this->only([self::USERNAME_COLUMN]);
    }
}
