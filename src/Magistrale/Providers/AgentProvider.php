<?php namespace Magistrale\Providers;

use Framework\Providers\AbstractProvider;
use League\Container\ServiceProvider\BootableServiceProviderInterface;
use Magistrale\Contracts\AgentInterface;
use Symfony\Component\Filesystem\Filesystem;

final class AgentProvider extends AbstractProvider implements BootableServiceProviderInterface
{
    private array $agents = [];

    public function provides(string $id): bool
    {
        return is_subclass_of($id, AgentInterface::class);
    }

    public function boot(): void
    {
        $this->agents = $this->container()->get('agents');
    }

    public function register(): void
    {
        foreach($this->agents as $agent => $options) $this->container()->add($agent)->addArguments([Filesystem::class, $options]);
    }
}
