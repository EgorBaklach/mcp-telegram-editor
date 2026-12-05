<?php namespace Magistrale\Providers;

use DateInterval;
use DateTimeImmutable;
use Framework\Providers\AbstractProvider;
use Magistrale\Contracts\{
    CacheInterface,
    CallbackInterface,
    OperableInterface
};
use Magistrale\Traits\OperableTrait;
use NoDiscard;
use RuntimeException;
use Throwable;

final class RedisProvider extends AbstractProvider
{
    protected array $provides = [
        CacheInterface::class,
    ];

    public function register(): void
    {
        $this->container()->addShared(CacheInterface::class)->addArgument('redis')->setConcrete(fn(array $config) => new class($config) implements CacheInterface, OperableInterface
        {
            use OperableTrait;

            public function __construct(public readonly array $config) {}

            public function setCallback(CallbackInterface $callback): void
            {
                $callback->container['redis.encode'] = function(array $args): string
                {
                    $eol = chr(13).PHP_EOL; $payload = '*'.count($args).$eol;

                    foreach($args as $arg)
                    {
                        $item = (string) $arg; $payload .= '$'.strlen($item).$eol.$item.$eol;
                    }

                    return $payload;
                };

                $this->callback = $callback;
            }

            public function get(string $key, mixed $default = null): mixed
            {
                $value = $this->command('GET', $key); return $value ?? $default;
            }

            public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
            {
                if($ttl instanceof DateInterval) $ttl = new DateTimeImmutable()->add($ttl)->getTimestamp() - time();

                if($ttl !== null && $ttl <= 0) return $this->delete($key);

                $extra = $ttl !== null ? ['EX', (string) $ttl] : [];

                return $this->command('SET', $key, (string) $value, ...$extra) === 'OK';
            }

            public function delete(string $key): bool
            {
                try
                {
                    return (int) $this->command('DEL', $key) > 0;
                }
                catch(Throwable)
                {
                    return false;
                }
            }

            public function clear(): bool
            {
                return $this->command('FLUSHDB') === 'OK';
            }

            public function getMultiple(iterable $keys, mixed $default = null): iterable
            {
                $keys = is_array($keys) ? array_values($keys) : iterator_to_array($keys, false); if(!$keys) return [];

                return array_combine($keys, array_map(fn(mixed $v): mixed => $v ?? $default, $this->command('MGET', ...$keys)));
            }

            public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
            {
                return array_all(is_array($values) ? $values : iterator_to_array($values), fn(mixed $v, mixed $k): bool => $this->set((string) $k, $v, $ttl));
            }

            public function deleteMultiple(iterable $keys): bool
            {
                if(!$keys = is_array($keys) ? array_values($keys) : iterator_to_array($keys, false)) return true;

                try
                {
                    return (int) $this->command('DEL', ...$keys) >= 0;
                }
                catch(Throwable)
                {
                    return false;
                }
            }

            public function has(string $key): bool
            {
                return (int) $this->command('EXISTS', $key) > 0;
            }

            #[NoDiscard]
            public function locked(string $key, ?int $ttl = null): bool
            {
                $ttl ??= $this->config['ttl']; return $this->command('SET', $key, '1', 'NX', 'EX', (string) $ttl) !== 'OK';
            }

            public function command(mixed ...$args): mixed
            {
                if(!$socket = @fsockopen($this->config['host'], (int) $this->config['port'], $errno, $errstr, (float) $this->config['timeout']))
                {
                    throw new RuntimeException('Redis connection failed: '.$errstr.' ('.$errno.')');
                }

                stream_set_timeout($socket, (int) $this->config['timeout']);

                try
                {
                    fwrite($socket, $this->callback->redis('encode', $args)); return $this->read($socket);
                }
                finally
                {
                    fclose($socket);
                }
            }

            private function read($socket): mixed
            {
                $line = fgets($socket); if($line === false) throw new RuntimeException('Redis empty response'); $payload = substr($line, 1, -2); $length = (int) $payload;

                return match($line[0])
                {
                    '+' => $payload,
                    ':' => $length,
                    '$' => $length === -1 ? null : substr(stream_get_contents($socket, $length + 2), 0, -2),
                    '*' => $length < 0 ? null : array_map(fn() => $this->read($socket), $length ? range(1, $length) : []),
                    '-' => throw new RuntimeException('Redis error: '.$payload),
                    default => $payload,
                };
            }
        });
    }
}
