<?php namespace Magistrale\Dispatchers\Queue;

use League\Container\DefinitionContainerInterface;
use Magistrale\Contracts\{CacheInterface, ConsoleLoggerInterface, DispatcherInterface, MacroableInterface, ObservableInterface};
use Magistrale\Traits\{MacroableTrait, ObservableTrait};

abstract class AbstractDispatcher implements DispatcherInterface, MacroableInterface, ObservableInterface
{
    use MacroableTrait, ObservableTrait;

    public readonly array $config;

    public function __construct(public readonly DefinitionContainerInterface $container, public readonly CacheInterface $cache, public readonly ConsoleLoggerInterface $logger)
    {
        $this->config = $this->container->get('queue');
    }
}
