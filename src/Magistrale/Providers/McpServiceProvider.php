<?php namespace Magistrale\Providers;

use Framework\Providers\AbstractProvider;
use Laminas\Diactoros\StreamFactory;
use League\Container\DefinitionContainerInterface;
use League\Container\ServiceProvider\BootableServiceProviderInterface;
use Magistrale\Logging\StderrLogger;
use Mcp\Server\{Builder, Server};
use Mcp\Server\Session\FileSessionStore;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

final class McpServiceProvider extends AbstractProvider implements BootableServiceProviderInterface
{
    private array $settings;

    protected array $provides = [
        DefinitionContainerInterface::class,
        LoggerInterface::class,
        Server::class,
        StreamFactoryInterface::class,
    ];

    public function boot(): void
    {
        $this->settings = $this->container()->get('mcp');
    }

    public function register(): void
    {
        // 1. DefinitionContainer
        $this->container()->add(DefinitionContainerInterface::class, $this->container());

        // 2. Logger
        $this->container()->add(LoggerInterface::class, fn (): StderrLogger => new StderrLogger($this->settings['logging']['stream']));

        // 3. StreamFactory
        $this->container()->add(StreamFactoryInterface::class, StreamFactory::class);

        // 4. MCP Server
        $this->container()->add(Server::class, function (): Server
        {
            $builder = (new Builder())
                ->setServerInfo($this->settings['server_name'], $this->settings['server_ver'])
                ->setLogger($this->container()->get(LoggerInterface::class))
                ->setSession(new FileSessionStore($this->settings['session_dir']))
                ->setContainer($this->container())
                ->withoutModernEra();

            foreach($this->settings['tools'] as $tool) $builder->addTool(...$tool);

            return $builder->build();
        });
    }
}
