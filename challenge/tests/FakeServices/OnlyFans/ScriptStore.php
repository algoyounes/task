<?php

declare(strict_types=1);

namespace Tests\FakeServices\OnlyFans;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\RedisManager;

class ScriptStore
{
    private const SCRIPT_KEY = 'fake-upstream:script:';
    private const REVISION_KEY = 'fake-upstream:revision:';
    private const STATS_KEY = 'fake-upstream:stats:';
    private const NEXT_STEP = <<<'LUA'
        if redis.call('LLEN', KEYS[1]) > 1 then
            return redis.call('LPOP', KEYS[1])
        end
        return redis.call('LINDEX', KEYS[1], 0)
        LUA;

    public function __construct(private RedisManager $redis)
    {
    }

    /**
     * @param list<ScriptStep> $steps
     */
    public function set(string $client, array $steps): void
    {
        $key = self::SCRIPT_KEY.$client;

        $this->connection()->del($key);
        $this->connection()->rpush($key, ...array_map('json_encode', $steps));
    }

    public function next(string $client): ?ScriptStep
    {
        $step = $this->connection()->eval(self::NEXT_STEP, 1, self::SCRIPT_KEY.$client);

        return is_string($step) ? ScriptStep::createFromArray(json_decode($step, true)) : null;
    }

    public function remaining(string $client): int
    {
        return (int) $this->connection()->llen(self::SCRIPT_KEY.$client);
    }

    public function nextRevision(string $username, int $floor): int
    {
        $key = self::REVISION_KEY.$username;
        $revision = (int) $this->connection()->incr($key);

        if ($revision >= $floor) {
            return $revision;
        }

        $this->connection()->set($key, $floor);

        return $floor;
    }

    public function record(string $client, string $field): void
    {
        $this->connection()->hincrby(self::STATS_KEY.$client, $field, 1);
    }

    /**
     * @return array<string, int>
     */
    public function stats(string $client): array
    {
        return array_map('intval', $this->connection()->hgetall(self::STATS_KEY.$client));
    }

    public function reset(string $client, array $usernames): void
    {
        $this->connection()->del(self::SCRIPT_KEY.$client, self::STATS_KEY.$client, ...array_map(fn (string $u) => self::REVISION_KEY.$u, $usernames));
    }

    private function connection(): Connection
    {
        return $this->redis->connection();
    }
}