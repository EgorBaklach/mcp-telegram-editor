<?php namespace Tests;

use Cli\Commands\QueueManagerCommand;
use InvalidArgumentException;
use Magistrale\Agents\AgyAgent;
use Magistrale\Contracts\CacheInterface;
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

    #[TestDox('QueueMixin::cron: корректно вычисляет совпадения 5-польных масок (*, */N, списки A,B,C и диапазоны A-B)')]
    public function testCronExpressionParser(): void
    {
        $ts0600 = mktime(6, 0, 0, 10, 29, 2026);
        $ts0610 = mktime(6, 10, 0, 10, 29, 2026);
        $ts0620 = mktime(6, 20, 0, 10, 29, 2026);
        $ts0700 = mktime(7, 0, 0, 10, 29, 2026);

        $this->assertSame($this->dispatcher, $this->dispatcher->cron('0 */6 * * *', $ts0600));
        $this->assertNull($this->dispatcher->cron('0 */6 * * *', $ts0700));
        $this->assertNull($this->dispatcher->cron('0 */6 * * *', $ts0610));

        $this->assertSame($this->dispatcher, $this->dispatcher->cron('10,30,50 * * * *', $ts0610));
        $this->assertNull($this->dispatcher->cron('10,30,50 * * * *', $ts0620));

        $this->assertSame($this->dispatcher, $this->dispatcher->cron('*/15 * * * *', $ts0600));
        $this->assertNull($this->dispatcher->cron('*/15 * * * *', $ts0610));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('*/30 * * * *', $ts0600));
        $this->assertNull($this->dispatcher->cron('*/30 * * * *', $ts0620));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('@hourly', $ts0600));
        $this->assertNull($this->dispatcher->cron('@hourly', $ts0610));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('@daily', mktime(0, 0, 0, 10, 29, 2026)));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('0 0 * * 7', mktime(0, 0, 0, 11, 1, 2026)));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('20,40 * * * *', $ts0620));
        $this->assertSame($this->dispatcher, $this->dispatcher->cron('0-20 5-7 * * 1-5', $ts0610));
        $this->assertNull($this->dispatcher->cron('25-50 5-7 * * 1-5', $ts0610));

        $this->expectException(InvalidArgumentException::class);
        $this->dispatcher->cron('invalid cron string', $ts0600);
    }

    #[TestDox('QueueManagerCommand и QueueMixin: дедуплицируют push, читают RESP-массивы и управляют очередью (--status, --switch, --remove, --clear)')]
    public function testQueueManagementLifecycle(): void
    {
        $output = new BufferedOutput();

        $this->assertTrue($this->dispatcher->push('source:monitor --fl'));
        $this->assertFalse($this->dispatcher->push('source:monitor --fl'));
        $this->assertTrue($this->dispatcher->push('source:monitor --hh'));
        $this->assertSame(['source:monitor --fl', 'source:monitor --hh'], $this->dispatcher->pending());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--switch' => true]), $output));
        $this->assertFalse($this->dispatcher->state());
        $this->assertStringContainsString('Очередь поставлена на паузу', $output->fetch());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--status' => true]), $output));
        $statusText = $output->fetch();
        $this->assertStringContainsString('На паузе', $statusText);
        $this->assertStringContainsString('1. source:monitor --fl', $statusText);
        $this->assertStringContainsString('2. source:monitor --hh', $statusText);

        $this->assertSame(Command::FAILURE, $this->command->run(new ArrayInput(['--remove' => null]), $output));
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--remove' => 'source:monitor --fl']), $output));
        $this->assertSame(['source:monitor --hh'], $this->dispatcher->pending());

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--switch' => true]), $output));
        $this->assertTrue($this->dispatcher->state());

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

        $this->container->add(AgyAgent::class, $agent);

        $this->dispatcher->cron('0 */6 * * *', mktime(6, 0, 0, 10, 29, 2026))?->push('source:monitor --openrouter');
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
