<?php namespace Magistrale\Contracts;

use Psr\SimpleCache\CacheInterface as PsrCacheInterface;

/**
 * @property-read array $config
 */
interface CacheInterface extends PsrCacheInterface
{
    public function locked(string $key, ?int $ttl = null): bool;

    public function command(mixed ...$args): mixed;
}
