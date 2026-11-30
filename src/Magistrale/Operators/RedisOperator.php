<?php namespace Magistrale\Operators;

use Magistrale\Contracts\OperatorInterface;

class RedisOperator implements OperatorInterface
{
    public function __invoke(): array
    {
        return [
            'redis.encode' => function(array $args): string
            {
                $eol = chr(13).PHP_EOL; $payload = '*'.count($args).$eol;

                foreach($args as $arg)
                {
                    $item = (string) $arg; $payload .= '$'.strlen($item).$eol.$item.$eol;
                }

                return $payload;
            },
        ];
    }
}
