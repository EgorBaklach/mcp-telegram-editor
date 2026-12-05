<?php namespace App\Dispatchers\Source;

use App\Enums\SourceStatus;
use App\Traits\PendingTrait;
use Magistrale\Contracts\PendingInterface;
use RuntimeException;
use Throwable;

class HHDispatcher extends AbstractDispatcher implements PendingInterface
{
    use PendingTrait;

    public function dispatch(mixed $payload = null): bool
    {
        $this->results = []; $this->upsert = [];

        try
        {
            $this->model::query()->where('created_at', '<', date('Y-m-d H:i:s', strtotime($this->client->config['criteria']['ttl'])))->delete();

            if(!$this->callback->fetch('native') && !$this->callback->fetch('rss')) throw new RuntimeException('HH.ru catalog and RSS fetch failed');

            foreach($this->model::ingest(array_reverse($this->upsert), 'hash') as $hash)
            {
                if(!$description = $this->callback->fetch('description', $vacancy = $this->upsert[$hash])) continue;

                $this->results[] = ['description' => $description, 'status' => SourceStatus::pending->value] + $vacancy;
            }

            $this->model::upsert($this->results, ['vacancy_id'], ['description', 'status']);

            $this->logger->info(sprintf('HH sync: %d new', count($this->results)));

            return true;
        }
        catch(Throwable $e)
        {
            $this->logger->error('HH sync failed: '.(string) $e); $this->observer->update($e); $this->results = [];
        }

        return false;
    }
}
