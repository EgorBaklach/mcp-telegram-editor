<?php namespace Magistrale\Agents;

class HermesAgent extends AbstractAgent
{
    public function prepare(string $source, string $model): void {}

    public function run(string $prompt, array $command = []): bool
    {
        $this->initialize($command);
        $this->session();
        $this->prompt($prompt);

        return true;
    }

    protected function initialize(array $command = []): void {}

    protected function session(): void {}

    protected function prompt(string $prompt): void {}

    protected function approve(string|int $id): void {}

    public function cleanup(): void {}
}
