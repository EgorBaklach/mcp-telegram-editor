<?php namespace Magistrale\Dispatchers\Queue;

class ClearDispatcher extends AbstractDispatcher
{
    public function dispatch(mixed $payload = null): bool
    {
        $this->cache->delete($this->config['keys']['pending']); return $this->logger->info('Очередь ожидания полностью очищена.');
    }
}
