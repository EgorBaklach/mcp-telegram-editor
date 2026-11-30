<?php namespace Magistrale\Agents;

use Magistrale\Contracts\AgentInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

abstract class AbstractAgent implements AgentInterface
{
    protected array $args = [];

    protected string $output = '';

    protected string $error = '';

    public function __construct(protected readonly Filesystem $fs, protected array $options = []) {}

    public function run(string $prompt): bool
    {
        $process = $this->process($prompt); $process->run();

        $this->output = trim($process->getOutput()); $this->error = trim($process->getErrorOutput());

        return $process->isSuccessful();
    }

    protected function process(string $prompt): Process
    {
        return new Process(...call_user_func($this->options['endpoint'], $prompt, ...$this->args));
    }

    public function output(): string
    {
        return $this->output;
    }

    public function error(): string
    {
        return $this->error;
    }
}
