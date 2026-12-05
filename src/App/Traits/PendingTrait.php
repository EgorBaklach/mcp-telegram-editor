<?php namespace App\Traits;

trait PendingTrait
{
    public function pending(): array
    {
        return $this->model::pending($this->client->config['criteria']['limit']);
    }

    public function count(): int
    {
        return $this->model::pendingCount();
    }
}
