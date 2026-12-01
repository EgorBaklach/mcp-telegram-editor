<?php namespace Framework\Inflectors;

use Framework\Contracts\Inflector\AggregateInflectorInterface;
use League\Container\ContainerAwareTrait;
use League\Container\Inflector\Inflector;
use Traversable;
use WeakMap;

class AggregateInflector implements AggregateInflectorInterface
{
    use ContainerAwareTrait;

    private array $inflectors = [];

    private WeakMap $inflected;

    public function __construct(array $inflectors)
    {
        $this->inflected = new WeakMap(); foreach($inflectors as $type => $inflector) $this->inflectors[] = $this->resolve($type, $inflector);
    }

    public function resolve(string $type, mixed $inflector): Inflector
    {
        return new Inflector($type, $inflector instanceof AbstractInflector ? $inflector : new $inflector($this));
    }

    public function add(string $type, ?callable $callback = null): Inflector
    {
        return $this->inflectors[] = $this->resolve($type, $callback);
    }

    public function getIterator(): Traversable
    {
        yield from $this->inflectors;
    }

    public function inflect(mixed $object): mixed
    {
        if(!is_object($object) || isset($this->inflected[$object])) return $object;

        foreach($this->getIterator() as $inflector)
        {
            /** @var Inflector $inflector */ $type = $inflector->getType(); if(!$object instanceof $type) continue;

            $inflector->setContainer($this->getContainer()); $inflector->inflect($object);
        }

        $this->inflected[$object] = true; return $object;
    }
}
