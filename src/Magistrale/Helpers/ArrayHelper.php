<?php namespace Magistrale\Helpers;

use Magistrale\Contracts\OperatorInterface;

class ArrayHelper implements OperatorInterface
{
    public function __invoke(): array
    {
        return [
            'array.get' => function(array $value, string $key, mixed $default = null): mixed
            {
                foreach(explode('.', $key) as $segment)
                {
                    if(!isset($value[$segment])) return $default; $value = $value[$segment];
                }

                return $value;
            }
        ];
    }
}
