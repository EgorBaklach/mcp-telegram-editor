<?php namespace Magistrale\Mixins;

use Closure;
use Magistrale\Contracts\MixinInterface;
use Magistrale\Dispatchers\Queue\AbstractDispatcher;

class QueueMixin implements MixinInterface
{
    public function pending(): Closure
    {
        return function(): array
        {
            /** @var AbstractDispatcher $this */ return $this->cache->command('LRANGE', $this->config['keys']['pending'], '0', '-1') ?: [];
        };
    }

    public function push(): Closure
    {
        return function(string $job): bool
        {
            /** @var AbstractDispatcher $this */ if(array_any($this->pending(), fn(string $item): bool => $item === $job)) return false;

            return (int) $this->cache->command('RPUSH', $this->config['keys']['pending'], $job) > 0;
        };
    }

    public function pause(): Closure
    {
        return function(): bool
        {
            /** @var AbstractDispatcher $this */ return $this->cache->get($this->config['keys']['paused']) === '1';
        };
    }
}
