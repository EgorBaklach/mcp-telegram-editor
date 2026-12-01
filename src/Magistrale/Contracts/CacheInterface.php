<?php namespace Magistrale\Contracts;

use NoDiscard;
use Psr\SimpleCache\CacheInterface as PsrCacheInterface;

/**
 * @property-read array $config
 */
interface CacheInterface extends PsrCacheInterface
{
    #[NoDiscard]
    public function locked(string $key, ?int $ttl = null): bool;

    public function command(mixed ...$args): mixed;
}
