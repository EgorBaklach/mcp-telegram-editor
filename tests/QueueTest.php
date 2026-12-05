<?php namespace Tests;

use App\Dispatchers\Source\{FLDispatcher, HHDispatcher, OpenRouterDispatcher};
use Cli\Commands\QueueManagerCommand;
use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Magistrale\Agents\AgyAgent;
use Magistrale\Contracts\{CacheInterface, DispatcherInterface, OperableInterface, PendingInterface};
use Magistrale\Dispatchers\Queue\WorkDispatcher;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\{BufferedOutput, NullOutput};
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class QueueTest extends TestCase
{
    private CacheInterface $cache;

    private Filesystem $fs;

    private QueueManagerCommand $command;

    private WorkDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->bootContainer();

        $this->cache = $this->container->get(CacheInterface::class);
        $this->fs = $this->container->get(Filesystem::class);
        $this->cleanupRedis();

        $this->command = $this->container->get(QueueManagerCommand::class);
        $this->command->setContainer($this->container)->construct();
        $this->command->logger->setOutput(new NullOutput());

        $this->dispatcher = $this->container->get(WorkDispatcher::class);
    }

    protected function tearDown(): void
    {
        $this->cleanupRedis();
        parent::tearDown();
    }

    private function cleanupRedis(): void
    {
        $this->cache->deleteMultiple(['queue:pending', 'queue:active', 'queue:paused', 'lock:queue:work', 'lock:queue:status', 'lock:queue:switch', 'lock:queue:remove', 'lock:queue:clear', 'lock:source:openrouter', 'lock:source:fl', 'lock:source:hh', 'lock:source:report']);
    }

    private function dispatcherWithTemplates(array $templates): WorkDispatcher
    {
        $container = $this->bootContainer(); $config = require __DIR__.'/../definitions/queue.php';

        $container->extend('queue')->setConcrete(['templates' => $templates + $config['templates']] + $config);

        return $container->get(WorkDispatcher::class);
    }

    private function assertThrowsInvalid(callable $callback, string $fragment): void
    {
        try
        {
            $callback(); $this->fail('Ожидалось исключение InvalidArgumentException: '.$fragment);
        }
        catch(InvalidArgumentException $e)
        {
            $this->assertStringContainsString($fragment, $e->getMessage());
        }
    }

    #[TestDox('ScheduleOperator: валидирует definitions/queue.php через schedule.due и корректно считает окна Будни vs Выходные (Asia/Yekaterinburg vs UTC)')]
    public function testWeekdaysScheduleAndTimezoneBoundaries(): void
    {
        $config = $this->container->get('queue'); $tz = new DateTimeZone('Asia/Yekaterinburg');

        foreach($config['schedules'] as $expression)
        {
            $result = $this->dispatcher->callback->schedule('due', $expression);

            $this->assertTrue($result === null || $result === $this->dispatcher);
        }

        $rules = $config['templates']['weekdays'];
        $due = fn(DateTimeImmutable|string $time, string $timezone = 'Asia/Yekaterinburg'): bool => array_any($rules, fn(string $rule): bool => new CronExpression($rule)->isDue($time, $timezone));

        // Будний день (четверг, Asia/Yekaterinburg): ночь раз в час, утро/вечер 30 мин, день 9-17 каждые 15 мин
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 03:00:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-10-29 03:30:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 06:30:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-10-29 06:15:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 09:00:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 09:15:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 17:45:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-10-29 18:15:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 18:30:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 22:30:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-29 23:00:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-10-29 23:30:00', $tz)));

        // Выходные (суббота и воскресенье, Asia/Yekaterinburg): без 15-минутного пика
        $this->assertTrue($due(new DateTimeImmutable('2026-10-31 12:00:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-10-31 12:15:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-10-31 12:30:00', $tz)));
        $this->assertFalse($due(new DateTimeImmutable('2026-11-01 15:15:00', $tz)));
        $this->assertTrue($due(new DateTimeImmutable('2026-11-01 15:30:00', $tz)));

        // Сдвиг часового пояса для одного Unix timestamp: 04:15 UTC === 09:15 Asia/Yekaterinburg
        $utc0415 = '@'.new DateTimeImmutable('2026-10-29 04:15:00', new DateTimeZone('UTC'))->getTimestamp();
        $this->assertTrue($due($utc0415, 'Asia/Yekaterinburg'));
        $this->assertFalse($due($utc0415, 'UTC'));
    }

    #[TestDox('ScheduleOperator: изолирует состояние между вызовами, раскрывает вложенные шаблоны и ловит циклы, дубликаты и битые маски')]
    public function testScheduleOperatorVulnerableEdgeCases(): void
    {
        $this->assertInstanceOf(OperableInterface::class, $this->dispatcher);

        $queue = $this->container->get('queue'); $tz = new DateTimeZone($queue['timezone']);
        $nextMinute = new DateTimeImmutable('+1 minute', $tz)->format('i H * * *');

        // Изоляция состояния между повторными вызовами (new self()): два вызова подряд не конфликтуют как дубликат
        $this->assertSame($this->dispatcher, $this->dispatcher->callback->schedule('due', '* * * * *'));
        $this->assertSame($this->dispatcher, $this->dispatcher->callback->schedule('due', '* * * * *'));
        $this->assertSame($this->dispatcher, $this->dispatcher->callback->schedule('due', ['weekdays', '* * * * *']));
        $this->assertNull($this->dispatcher->callback->schedule('due', $nextMinute));
        $this->assertNull($this->dispatcher->callback->schedule('due', []));

        // Уязвимые кейсы: дубликаты масок, битая маска в хвосте (несмотря на * * * * * первым), неизвестный шаблон
        $this->assertThrowsInvalid(fn() => $this->dispatcher->callback->schedule('due', ['weekdays', '@hourly']), 'Дублирующая cron-маска');
        $this->assertThrowsInvalid(fn() => $this->dispatcher->callback->schedule('due', ['@hourly', '@hourly']), 'Дублирующая cron-маска');
        $this->assertThrowsInvalid(fn() => $this->dispatcher->callback->schedule('due', ['* * * * *', 'invalid cron']), 'Невалидная cron-маска');
        $this->assertThrowsInvalid(fn() => $this->dispatcher->callback->schedule('due', 'unknown_template'), 'Невалидная cron-маска');

        // После выброса исключения оператор не «отравлен» и продолжает штатно работать
        $this->assertSame($this->dispatcher, $this->dispatcher->callback->schedule('due', '* * * * *'));

        // Вложенные шаблоны, самоцикл, взаимный цикл и ромбовидный дубликат
        $custom = $this->dispatcherWithTemplates([
            'always' => '* * * * *',
            'custom' => 'always',
            'extended' => ['weekdays', 'custom'],
            'self' => 'self',
            'cycle_a' => ['cycle_b'],
            'cycle_b' => ['cycle_a'],
            'base' => ['@hourly'],
            'branch_a' => ['base', '*/30 6-22 * * *'],
            'branch_b' => ['base', '*/15 9-17 * * 1-5'],
        ]);

        $this->assertSame($custom, $custom->callback->schedule('due', 'custom'));
        $this->assertSame($custom, $custom->callback->schedule('due', 'extended'));
        $this->assertThrowsInvalid(fn() => $custom->callback->schedule('due', 'self'), 'Циклическая ссылка на шаблон: self');
        $this->assertThrowsInvalid(fn() => $custom->callback->schedule('due', 'cycle_a'), 'Циклическая ссылка на шаблон: cycle_a');
        $this->assertThrowsInvalid(fn() => $custom->callback->schedule('due', ['branch_a', 'branch_b']), 'Дублирующая cron-маска в расписании: @hourly');
    }

    #[TestDox('QueueManagerCommand и QueueMixin: дедуплицируют 1-й элемент и команды с точкой, управляют паузой (pause) и очередью')]
    public function testQueueManagementLifecycle(): void
    {
        $output = new BufferedOutput();

        // Уязвимые кейсы push(): дубликат элемента с индексом 0 и задача с точкой в аргументах
        $this->assertTrue($this->dispatcher->push('source:monitor --fl'));
        $this->assertFalse($this->dispatcher->push('source:monitor --fl'));
        $this->assertTrue($this->dispatcher->push('source:monitor --hh'));
        $this->assertTrue($this->dispatcher->push('source:monitor --arg=v1.0'));
        $this->assertFalse($this->dispatcher->push('source:monitor --arg=v1.0'));
        $this->assertSame(['source:monitor --fl', 'source:monitor --hh', 'source:monitor --arg=v1.0'], $this->dispatcher->pending());

        $this->assertFalse($this->dispatcher->pause());
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--switch' => true]), $output));
        $this->assertTrue($this->dispatcher->pause());
        $this->assertStringContainsString('Очередь поставлена на паузу', $output->fetch());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--status' => true]), $output));
        $statusText = $output->fetch();
        $this->assertStringContainsString('На паузе', $statusText);
        $this->assertStringContainsString('1. source:monitor --fl', $statusText);
        $this->assertStringContainsString('2. source:monitor --hh', $statusText);

        $this->assertSame(Command::FAILURE, $this->command->run(new ArrayInput(['--remove' => null]), $output));
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--remove' => 'source:monitor --fl']), $output));
        $this->assertSame(['source:monitor --hh', 'source:monitor --arg=v1.0'], $this->dispatcher->pending());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--switch' => true]), $output));
        $this->assertFalse($this->dispatcher->pause());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--clear' => true]), $output));
        $this->assertSame([], $this->dispatcher->pending());
    }

    #[TestDox('WorkDispatcher: выполняет очередь строго последовательно (FIFO), обновляет active и останавливается при паузе')]
    public function testWorkDispatcherSequentialExecutionAndPause(): void
    {
        $executed = [];
        $dispatcher = $this->dispatcher;
        $agents = $this->container->get('agents');

        $agent = new class($this->fs, $agents[AgyAgent::class], $executed, $dispatcher) extends AgyAgent
        {
            public function __construct(Filesystem $fs, array $options, private array &$executed, private WorkDispatcher $dispatcher)
            {
                parent::__construct($fs, $options);
            }

            protected function process(string $prompt): Process
            {
                $this->executed[] = $this->dispatcher->cache->get($this->dispatcher->config['keys']['active']);

                if(count($this->executed) === 1) $this->dispatcher->cache->set($this->dispatcher->config['keys']['paused'], '1');

                return new Process(['php', '-r', 'echo "Done";']);
            }
        };

        $stub = new class implements DispatcherInterface, PendingInterface
        {
            public function dispatch(mixed $payload = null): bool
            {
                return true;
            }

            public function pending(): array
            {
                return [];
            }

            public function count(): int
            {
                return 1;
            }
        };

        foreach([OpenRouterDispatcher::class, FLDispatcher::class, HHDispatcher::class] as $source) $this->container->add($source, $stub);

        $this->container->add(AgyAgent::class, $agent);

        $this->dispatcher->callback->schedule('due', '* * * * *')?->push('source:monitor --openrouter');
        $this->dispatcher->push('source:monitor --invalid');
        $this->dispatcher->push('source:monitor --fl');
        $this->dispatcher->push('source:monitor --hh');
        $this->assertSame(['source:monitor --openrouter', 'source:monitor --invalid', 'source:monitor --fl', 'source:monitor --hh'], $this->dispatcher->pending());

        $output = new BufferedOutput();
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--work' => true]), $output));

        $this->assertSame(['source:monitor --openrouter'], $executed);
        $this->assertNull($this->cache->get($this->dispatcher->config['keys']['active']));
        $this->assertSame(['source:monitor --invalid', 'source:monitor --fl', 'source:monitor --hh'], $this->dispatcher->pending());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--work' => true]), $output));
        $this->assertStringContainsString('Очередь поставлена на паузу', $output->fetch());
        $this->assertSame(['source:monitor --invalid', 'source:monitor --fl', 'source:monitor --hh'], $this->dispatcher->pending());

        $this->cache->delete($this->dispatcher->config['keys']['paused']);
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--work' => true]), $output));
        $this->assertStringContainsString('Ошибка выполнения задачи source:monitor --invalid', $output->fetch());
        $this->assertSame(['source:monitor --openrouter', 'source:monitor --fl', 'source:monitor --hh'], $executed);
        $this->assertSame([], $this->dispatcher->pending());
    }
}