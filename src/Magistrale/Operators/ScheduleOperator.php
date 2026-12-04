<?php namespace Magistrale\Operators;

use Cron\CronExpression;
use InvalidArgumentException;
use Magistrale\Contracts\OperatorInterface;
use Magistrale\Dispatchers\Queue\AbstractDispatcher;

class ScheduleOperator implements OperatorInterface
{
    private array $rules = [];

    private array $visited = [];

    public function __invoke(AbstractDispatcher $dispatcher): array
    {
        return [
            'schedule.due' => function(mixed $expression) use ($dispatcher): ?AbstractDispatcher
            {
                foreach(new self()->resolve($dispatcher->config['templates'], $expression) as $rule)
                {
                    if(new CronExpression($rule)->isDue('now', $dispatcher->config['timezone'])) return $dispatcher;
                }

                return null;
            },
        ];
    }

    private function resolve(array $templates, mixed $expression): array
    {
        foreach((array) $expression as $item)
        {
            if($expand = $templates[$item] ?? [])
            {
                if(array_any($this->visited, fn(string $name): bool => $name === $item)) throw new InvalidArgumentException('Циклическая ссылка на шаблон: '.$item);

                $this->visited[] = $item; $this->resolve($templates, $expand); array_pop($this->visited); continue;
            }

            if(array_any($this->rules, fn(string $rule): bool => $rule === $item)) throw new InvalidArgumentException('Дублирующая cron-маска в расписании: '.$item);

            if(!CronExpression::isValidExpression($item)) throw new InvalidArgumentException('Невалидная cron-маска в расписании: '.$item);

            $this->rules[] = $item;
        }

        return $this->rules;
    }
}