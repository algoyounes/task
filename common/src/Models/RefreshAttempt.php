<?php

declare(strict_types=1);

namespace FansApi\Common\Models;

use Carbon\CarbonImmutable;
use FansApi\Common\Enums\RefreshOutcome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class RefreshAttempt extends Model
{
    use MassPrunable;

    public const TABLE = 'refresh_attempts';
    public const ID_COLUMN = 'id';
    public const PROFILE_ID_COLUMN = 'profile_id';
    public const ACCOUNT_ID_COLUMN = 'account_id';
    public const JOB_ID_COLUMN = 'job_id';
    public const ATTEMPT_COLUMN = 'attempt';
    public const OUTCOME_COLUMN = 'outcome';
    public const HTTP_STATUS_COLUMN = 'http_status';
    public const ERROR_COLUMN = 'error';
    public const REVISION_COLUMN = 'revision';
    public const DURATION_MS_COLUMN = 'duration_ms';
    public const RESPONSE_SAMPLE_COLUMN = 'response_sample';
    public const CREATED_AT_COLUMN = 'created_at';

    public const UPDATED_AT = null;

    public const RETENTION_DAYS = 30;

    protected $table = self::TABLE;

    protected $guarded = [];

    private ?Profile $profile = null;
    private ?Account $account = null;

    protected $casts = [
        self::PROFILE_ID_COLUMN => 'integer',
        self::ACCOUNT_ID_COLUMN => 'integer',
        self::ATTEMPT_COLUMN => 'integer',
        self::OUTCOME_COLUMN => RefreshOutcome::class,
        self::HTTP_STATUS_COLUMN => 'integer',
        self::REVISION_COLUMN => 'integer',
        self::DURATION_MS_COLUMN => 'integer',
        self::CREATED_AT_COLUMN => 'immutable_datetime',
    ];

    public function prunable(): Builder
    {
        return static::query()->where(self::CREATED_AT_COLUMN, '<', CarbonImmutable::now()->subDays(self::RETENTION_DAYS));
    }

    public function getId(): int
    {
        return $this->getAttribute(self::ID_COLUMN);
    }

    public function getProfile(): ?Profile
    {
        return $this->profile;
    }

    public function setProfile(Profile $profile): self
    {
        $this->profile = $profile;

        return $this;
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

    public function getProfileId(): int
    {
        return $this->getAttribute(self::PROFILE_ID_COLUMN);
    }

    public function getAccountId(): int
    {
        return $this->getAttribute(self::ACCOUNT_ID_COLUMN);
    }

    public function getJobId(): ?string
    {
        return $this->getAttribute(self::JOB_ID_COLUMN);
    }

    public function getAttempt(): int
    {
        return $this->getAttribute(self::ATTEMPT_COLUMN);
    }

    public function getOutcome(): RefreshOutcome
    {
        return $this->getAttribute(self::OUTCOME_COLUMN);
    }

    public function getHttpStatus(): ?int
    {
        return $this->getAttribute(self::HTTP_STATUS_COLUMN);
    }

    public function getError(): ?string
    {
        return $this->getAttribute(self::ERROR_COLUMN);
    }

    public function getRevision(): ?int
    {
        return $this->getAttribute(self::REVISION_COLUMN);
    }

    public function getDurationMs(): int
    {
        return $this->getAttribute(self::DURATION_MS_COLUMN);
    }

    public function getResponseSample(): ?string
    {
        return $this->getAttribute(self::RESPONSE_SAMPLE_COLUMN);
    }

    public function getCreatedAt(): CarbonImmutable
    {
        return $this->getAttribute(self::CREATED_AT_COLUMN);
    }
}
