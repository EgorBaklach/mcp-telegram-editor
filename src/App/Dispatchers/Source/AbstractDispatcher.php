<?php namespace App\Dispatchers\Source;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use Magistrale\Clients\AbstractClient as Client;
use Magistrale\Contracts\{DispatcherInterface, MacroableInterface, ObservableInterface, OperableInterface, ResultInterface};
use Magistrale\Traits\{MacroableTrait, ObservableTrait, OperableTrait};
use Psr\Log\LoggerInterface;

abstract class AbstractDispatcher implements DispatcherInterface, ResultInterface, MacroableInterface, OperableInterface, ObservableInterface
{
    use MacroableTrait, OperableTrait, ObservableTrait;

    public readonly Client $client;

    public readonly Model $model;

    protected array $results = [];

    protected array $upsert = [];

    public function __construct(protected readonly Capsule $capsule, protected readonly LoggerInterface $logger) {}

    public function setup(Client $client, Model $model): void
    {
        $this->client = $client; $this->model = $model;
    }

    public function getResults(): array
    {
        return $this->results;
    }
}
