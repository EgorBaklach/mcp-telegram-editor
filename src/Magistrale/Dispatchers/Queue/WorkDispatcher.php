<?php namespace Magistrale\Dispatchers\Queue;

use Framework\Contracts\Console\ConsoleInterface;
use Symfony\Component\Console\Input\StringInput;
use Throwable;

class WorkDispatcher extends AbstractDispatcher
{
    public function dispatch(mixed $payload = null): bool
    {
        if($this->pause()) return $this->logger->comment('Очередь поставлена на паузу.');

        foreach($this->config['schedules'] as $job => $expression) $this->callback->schedule('due', $expression)?->push($job);

        while($job = $this->cache->command('LPOP', $this->config['keys']['pending']))
        {
            $this->cache->set($payload['lock'], '1', $this->cache->config['ttl']);
            $this->cache->set($this->config['keys']['active'], $job, $this->cache->config['ttl']);

            try
            {
                [$command, $args] = array_pad(explode(' ', $job, 2), 2, '');

                $this->container->get(ConsoleInterface::class)->get($command)->run(new StringInput($args), $this->logger->getOutput());
            }
            catch(Throwable $e)
            {
                $this->observer->update($e); $this->logger->error('Ошибка выполнения задачи '.$job.': '.$e->getMessage());
            }
            finally
            {
                $this->cache->delete($this->config['keys']['active']);
            }

            if($this->pause()) break;
        }

        return true;
    }
}
