<?php namespace Cli\Commands;

use Magistrale\Contracts\{AgentInterface, DispatcherInterface, ObservableInterface, PendingInterface};
use Magistrale\Traits\ObservableTrait;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'source:monitor', description: 'Синхронизирует источник и при наличии pending-записей запускает AI-агента (source-monitor)')]
class SourceMonitorCommand extends AbstractCommand implements ObservableInterface
{
    use ObservableTrait;

    public function handle(string $source, array $config, mixed $payload = null): bool
    {
        /** @var DispatcherInterface&PendingInterface $dispatcher */ $dispatcher = $this->container->get($config['dispatcher']);

        $this->logger->comment('Синхронизация источника '.$source.' ('.$dispatcher::class.')...');

        if(!$dispatcher->dispatch($payload)) return $this->logger->error('Сбой синхронизации источника '.$source.'.');

        if(!$count = $dispatcher->count()) return $this->logger->info('Нет pending-записей для источника '.$source.'. Запуск AI-агента пропущен.');

        [$class, $model] = $config['agent']; /** @var AgentInterface $agent */ $agent = $this->container->get($class);

        try
        {
            $this->logger->comment('В очереди (pending) записей: '.$count.'. Запуск AI-агента ('.$agent::class.') модель ('.$model.') для источника '.$source.'...');

            $agent->prepare($source, $model);

            if(!$agent->run('Активируй скилл source-monitor и обработай pending-записи источника: '.$source))
            {
                throw new RuntimeException('Ошибка выполнения агента ('.$source.'): '.($agent->error() ?: $agent->output()));
            }

            if($output = $agent->output()) $this->logger->comment($output);

            return $this->logger->info('Мониторинг источника '.$source.' успешно завершен.');
        }
        catch(Throwable $e)
        {
            $this->observer->update($e); return $this->logger->error('Сбой запуска агента ('.$source.'): '.$e->getMessage());
        }
        finally
        {
            $agent->cleanup();
        }
    }
}
