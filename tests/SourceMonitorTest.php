<?php namespace Tests;

use App\Dispatchers\Source\ReportDispatcher;
use App\Models\{FLOrder, HHVacancy, OpenRouterModel};
use Cli\Commands\{SourceMonitorCommand, SourceReportCommand};
use DateInterval;
use Illuminate\Database\Capsule\Manager as Capsule;
use League\Plates\Engine as Template;
use Magistrale\Agents\{AgyAgent, HermesAgent};
use Magistrale\Contracts\{CacheInterface, OperableInterface};
use PHPUnit\Framework\Attributes\TestDox;
use Psr\SimpleCache\CacheInterface as PsrCacheInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\{BufferedOutput, NullOutput};
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class SourceMonitorTest extends TestCase
{
    private CacheInterface $cache;

    private Filesystem $fs;

    private SourceMonitorCommand $command;

    protected function setUp(): void
    {
        $this->bootContainer();

        $this->cache = $this->container->get(CacheInterface::class);
        $this->fs = $this->container->get(Filesystem::class);
        $this->cache->deleteMultiple(['lock:source:openrouter', 'lock:source:fl', 'lock:source:hh', 'lock:source:report', 'lock:source:test', 'cache:test:a', 'cache:test:b']);

        $this->command = $this->container->get(SourceMonitorCommand::class);
        $this->command->setContainer($this->container);
        $this->command->construct();
        $this->command->logger->setOutput(new NullOutput());
    }

    protected function tearDown(): void
    {
        $this->cache->deleteMultiple(['lock:source:openrouter', 'lock:source:fl', 'lock:source:hh', 'lock:source:report', 'lock:source:test', 'cache:test:a', 'cache:test:b']);
        parent::tearDown();
    }

    #[TestDox('CacheInterface (PSR-16), RedisOperator и ArrayHelper: кодируют RESP-фреймы, работают с get/set/has/delete/Multiple/every/TTL и атомарными локами (SET NX EX)')]
    public function testRedisRespEncodingAndAtomicLockLifecycle(): void
    {
        $this->assertInstanceOf(PsrCacheInterface::class, $this->cache);
        $this->assertInstanceOf(OperableInterface::class, $this->cache);
        /** @var object $cache */ $cache = $this->cache;
        $this->assertSame("*2\r\n$3\r\nDEL\r\n$4\r\ntest\r\n", $cache->callback->redis('encode', ['DEL', 'test']));
        $this->assertTrue($cache->callback->array('every', [2, 4, 6], fn(int $v): bool => $v % 2 === 0));
        $this->assertFalse($cache->callback->array('every', [2, 3, 6], fn(int $v): bool => $v % 2 === 0));

        $this->assertSame($this->container->get('redis'), $this->cache->config);

        $this->assertSame('fallback', $this->cache->get('cache:test:a', 'fallback'));
        $this->assertFalse($this->cache->has('cache:test:a'));
        $this->assertTrue($this->cache->set('cache:test:a', 'val-a', new DateInterval('PT30S')));
        $this->assertTrue($this->cache->has('cache:test:a'));
        $this->assertSame('val-a', $this->cache->get('cache:test:a'));
        $this->assertTrue($this->cache->set('cache:test:a', 'expired', 0));
        $this->assertFalse($this->cache->has('cache:test:a'));

        $this->assertTrue($this->cache->setMultiple(['cache:test:a' => 'one', 'cache:test:b' => 'two'], 30));
        $this->assertSame(['cache:test:a' => 'one', 'cache:test:b' => 'two', 'cache:test:missing' => 'def'], $this->cache->getMultiple(['cache:test:a', 'cache:test:b', 'cache:test:missing'], 'def'));
        $this->assertTrue($this->cache->deleteMultiple(['cache:test:a', 'cache:test:b']));
        $this->assertFalse($this->cache->has('cache:test:a'));

        $this->assertFalse($this->cache->locked('lock:source:test', 30));
        $this->assertTrue($this->cache->locked('lock:source:test', 30));
        $this->assertTrue($this->cache->delete('lock:source:test'));
        $this->assertFalse($this->cache->delete('lock:source:test'));
    }

    #[TestDox('SourceMonitorCommand и AgyAgent: создают изолированный HOME, выполняют процесс и удаляют HOME + лок в finally')]
    public function testSourceMonitorCommandSuccessLifecycle(): void
    {
        $expectedHome = sys_get_temp_dir().'/agy-home-openrouter';
        $agents = $this->container->get('agents');

        $okAgent = new class($this->fs, $agents[AgyAgent::class], $expectedHome) extends AgyAgent
        {
            public function __construct(Filesystem $fs, array $options, private string $home)
            {
                parent::__construct($fs, $options);
            }

            protected function process(string $prompt): Process
            {
                return new Process(['php', '-r', 'if(!is_dir(getenv("HOME")."/.gemini/antigravity-cli")) exit(1); echo "No new models";'], null, ['HOME' => $this->home]);
            }
        };

        $this->container->add(AgyAgent::class, $okAgent);

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--openrouter' => true]), new NullOutput()));
        $this->assertDirectoryDoesNotExist($expectedHome);
        $this->assertFalse($this->cache->locked('lock:source:openrouter', 10));
    }

    #[TestDox('SourceMonitorCommand: возвращает false при сбое процесса агента, но гарантированно удаляет HOME и снимает лок в finally')]
    public function testSourceMonitorCommandFailureCleanup(): void
    {
        $expectedHome = sys_get_temp_dir().'/agy-home-openrouter';
        $agents = $this->container->get('agents');

        $failAgent = new class($this->fs, $agents[AgyAgent::class]) extends AgyAgent
        {
            protected function process(string $prompt): Process
            {
                return new Process(['php', '-r', 'fwrite(STDERR, "Fatal agent error"); exit(1);']);
            }
        };

        $this->container->add(AgyAgent::class, $failAgent);

        $this->assertSame(Command::FAILURE, $this->command->run(new ArrayInput(['--openrouter' => true]), new NullOutput()));
        $this->assertDirectoryDoesNotExist($expectedHome);
        $this->assertFalse($this->cache->locked('lock:source:openrouter', 10));
    }

    #[TestDox('SourceMonitorCommand: пропускает выполнение при удерживаемом Redis-локе и не снимает чужую блокировку')]
    public function testCommandSkipsWhenAlreadyLocked(): void
    {
        $this->assertFalse($this->cache->locked('lock:source:openrouter', 60));
        $agents = $this->container->get('agents');

        $called = false;
        $agent = new class($this->fs, $agents[AgyAgent::class], $called) extends AgyAgent
        {
            public function __construct(Filesystem $fs, array $options, private bool &$called)
            {
                parent::__construct($fs, $options);
            }

            protected function process(string $prompt): Process
            {
                $this->called = true; return new Process(['php', '-v']);
            }
        };

        $this->container->add(AgyAgent::class, $agent);

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--openrouter' => true]), new NullOutput()));
        $this->assertFalse($called);
        $this->assertTrue($this->cache->locked('lock:source:openrouter', 60));
    }

    #[TestDox('AgentProvider и SourceMonitorCommand: прокидывают модель в Process без 60s-лимита и поддерживают драйверы источников')]
    public function testSourceMonitorCommandExitCodesAndAgentProvider(): void
    {
        $agents = $this->container->get('agents');
        $commands = $this->container->get('commands');

        $inspector = new class($this->fs, $agents[AgyAgent::class]) extends AgyAgent
        {
            public function buildProcess(string $prompt): Process
            {
                return $this->process($prompt);
            }
        };

        $inspector->prepare('openrouter', $commands[SourceMonitorCommand::class]['openrouter']['agent'][1]);
        $openrouterProcess = $inspector->buildProcess('prompt-or');
        $this->assertNull($openrouterProcess->getTimeout());
        $this->assertStringContainsString('\'--print-timeout\' \'1200s\' \'--model\' \'gemini-4-neon-xhigh\' \'-p\' \'prompt-or\'', $openrouterProcess->getCommandLine());
        $inspector->cleanup();

        $inspector->prepare('fl', $commands[SourceMonitorCommand::class]['fl']['agent'][1]);
        $flProcess = $inspector->buildProcess('prompt-fl');
        $this->assertStringContainsString('\'--print-timeout\' \'1200s\' \'--model\' \'gemini-3.8-flash-high\' \'-p\' \'prompt-fl\'', $flProcess->getCommandLine());
        $inspector->cleanup();

        $agent = new class($this->fs, $agents[AgyAgent::class]) extends AgyAgent
        {
            protected function process(string $prompt): Process
            {
                return new Process(['php', '-r', 'echo "OK";']);
            }
        };

        $this->container->add(AgyAgent::class, $agent);
        $output = new BufferedOutput();

        $this->assertSame(Command::INVALID, $this->command->run(new ArrayInput([]), $output));

        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--openrouter' => true]), $output));
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--fl' => true]), $output));
        $this->assertSame(Command::SUCCESS, $this->command->run(new ArrayInput(['--hh' => true]), $output));

        $this->assertInstanceOf(HermesAgent::class, $hermes = $this->container->get(HermesAgent::class));
        $this->assertTrue($hermes->run('test'));
    }

    #[TestDox('SourceReportCommand и ReportDispatcher: агрегируют 24-часовую воронку из БД и отправляют сводный отчёт по шаблону report.plate.php')]
    public function testSourceReportCommandAndReportDispatcherFunnel(): void
    {
        $capsule = $this->container->get(Capsule::class);
        $capsule->getConnection()->beginTransaction();

        try
        {
            OpenRouterModel::query()->delete();
            FLOrder::query()->delete();
            HHVacancy::query()->delete();

            OpenRouterModel::insert([
                ['model_id' => 'v/m1:free', 'name' => 'M1', 'accessible' => 'free', 'published' => true, 'created_at' => date('Y-m-d H:i:s')],
                ['model_id' => 'v/m2:free', 'name' => 'M2', 'accessible' => 'free', 'published' => true, 'created_at' => date('Y-m-d H:i:s')],
                ['model_id' => 'v/m3:free', 'name' => 'M3', 'accessible' => 'free', 'published' => false, 'created_at' => date('Y-m-d H:i:s')],
                ['model_id' => 'v/old:free', 'name' => 'Old', 'accessible' => 'free', 'published' => true, 'created_at' => date('Y-m-d H:i:s', strtotime('-48 hours'))],
            ]);

            FLOrder::insert([
                ['project_id' => 101, 'hash' => md5('fl1'), 'title' => 'FL 1', 'link' => 'https://fl.ru/1', 'published' => true, 'created_at' => date('Y-m-d H:i:s')],
                ['project_id' => 102, 'hash' => md5('fl2'), 'title' => 'FL 2', 'link' => 'https://fl.ru/2', 'published' => false, 'created_at' => date('Y-m-d H:i:s')],
                ['project_id' => 103, 'hash' => md5('fl3'), 'title' => 'FL 3', 'link' => 'https://fl.ru/3', 'published' => null, 'created_at' => date('Y-m-d H:i:s')],
            ]);

            HHVacancy::insert([
                ['vacancy_id' => 201, 'hash' => md5('hh1'), 'title' => 'HH 1', 'link' => 'https://hh.ru/1', 'published' => true, 'created_at' => date('Y-m-d H:i:s')],
                ['vacancy_id' => 202, 'hash' => md5('hh2'), 'title' => 'HH 2', 'link' => 'https://hh.ru/2', 'published' => null, 'created_at' => date('Y-m-d H:i:s')],
            ]);

            $reportCommand = $this->container->get(SourceReportCommand::class);
            $reportCommand->setContainer($this->container)->construct();

            $this->assertSame(Command::SUCCESS, $reportCommand->run(new ArrayInput(['--daily' => true]), new NullOutput()));

            $dispatcher = $this->container->get(ReportDispatcher::class);
            $this->assertSame(['total' => 3, 'published' => 2], $openrouter = $dispatcher->callback->report('funnel', OpenRouterModel::class));
            $this->assertSame(['total' => 3, 'published' => 1], $fl = $dispatcher->callback->report('funnel', FLOrder::class));
            $this->assertSame(['total' => 2, 'published' => 1], $hh = $dispatcher->callback->report('funnel', HHVacancy::class));

            $rendered = $this->container->get(Template::class)->render('report', ['sources' => ['openrouter' => $openrouter, 'fl' => $fl, 'hh' => $hh]]);
            $this->assertStringContainsString('<b>🔹 OPENROUTER:</b><br>', $rendered);
            $this->assertStringContainsString('• Найдено за сутки: <b>3</b><br>', $rendered);
            $this->assertStringContainsString('• Опубликовано: <b>2</b><br>', $rendered);
        }
        finally
        {
            if($capsule->getConnection()->transactionLevel() > 0) $capsule->getConnection()->rollBack();

            $capsule->getConnection()->disconnect();
        }
    }
}
