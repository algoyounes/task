<?php

declare(strict_types=1);

namespace FansApi\Common\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Account extends Model
{
    public const TABLE = 'accounts';
    public const ID_COLUMN = 'id';
    public const NAME_COLUMN = 'name';
    public const BROWSER_ID_COLUMN = 'browser_id';
    public const USER_AGENT_COLUMN = 'user_agent';

    protected $table = self::TABLE;

    protected $guarded = [];

    /** @var Collection<int, Profile>|null */
    private ?Collection $profiles = null;

    public function getId(): int
    {
        return $this->getAttribute(self::ID_COLUMN);
    }

    public function getName(): string
    {
        return $this->getAttribute(self::NAME_COLUMN);
    }

    public function getBrowserId(): string
    {
        return $this->getAttribute(self::BROWSER_ID_COLUMN);
    }

    public function getUserAgent(): string
    {
        return $this->getAttribute(self::USER_AGENT_COLUMN);
    }

    /**
     * @return Collection<int, Profile>
     */
    public function getProfiles(): Collection
    {
        return $this->profiles ?? new Collection();
    }

    /**
     * @param Collection<int, Profile> $profiles
     */
    public function setProfiles(Collection $profiles): self
    {
        $this->profiles = $profiles;

        return $this;
    }
}
