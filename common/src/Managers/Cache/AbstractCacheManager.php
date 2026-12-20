<?php

declare(strict_types=1);

namespace FansApi\Common\Managers\Cache;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;

abstract class AbstractCacheManager
{
    public function __construct(
        private Repository $cache,
        private Config $config,
    ) {
    }

    protected function get(string $key): mixed
    {
        return $this->cache->get($this->cacheKey($key));
    }

    protected function set(string $key, mixed $value, int $ttl): bool
    {
        return $this->cache->set($this->cacheKey($key), $value, $ttl);
    }

    protected function delete(string $key): bool
    {
        return $this->cache->delete($this->cacheKey($key));
    }

    private function cacheKey(string $key): string
    {
        return sprintf('%s:%s', $this->config->get('app.env'), $key);
    }
}
