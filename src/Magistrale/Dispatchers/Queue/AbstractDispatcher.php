<?php namespace Magistrale\Dispatchers\Queue;

use League\Container\DefinitionContainerInterface;
use Magistrale\Contracts\{CacheInterface, ConsoleLoggerInterface, DispatcherInterface, MacroableInterface, ObservableInterface, OperableInterface};
use Magistrale\Traits\{MacroableTrait, ObservableTrait, OperableTrait};

abstract class AbstractDispatcher implements DispatcherInterface, MacroableInterface, ObservableInterface, OperableInterface
{
    use MacroableTrait, ObservableTrait, OperableTrait;

    public readonly array $config;

    public function __construct(public readonly DefinitionContainerInterface $container, public readonly CacheInterface $cache, public readonly ConsoleLoggerInterface $logger)
    {
        $this->config = $this->container->get('queue');
    }
}
