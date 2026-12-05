<?php namespace Tests;

use App\Dispatchers\Source\OpenRouterDispatcher;
use App\Enums\SourceStatus;
use App\Models\OpenRouterModel;
use App\Observers\TelegramObserver;
use App\Tools\OpenRouter\{GetPendingModelsTool, MarkModelTool};
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\{Request, Response};
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;
use Magistrale\Clients\OpenRouterClient;
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Http\Message\ResponseInterface;
use ValueError;

class OpenRouterTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        $this->bootContainer();

        $this->capsule = $this->container->get(Capsule::class);
        $this->capsule->getConnection()->beginTransaction();
        OpenRouterModel::query()->delete();
    }

    protected function tearDown(): void
    {
        if($this->capsule->getConnection()->transactionLevel() > 0)
        {
            $this->capsule->getConnection()->rollBack();
        }

        $this->capsule->getConnection()->disconnect();
        parent::tearDown();
    }

    #[TestDox('OpenRouterDispatcher: фильтрует платные модели, сохраняет бесплатные в status=pending и дедуплицирует без повторов')]
    public function testSyncDispatcherFiltersPaidDeduplicatesNullReleasedAtAndBackfills(): void
    {
        // Предварительно создаём существующую модель с released_at = NULL (уязвимый кейс для isset vs array_key_exists)
        OpenRouterModel::create([
            'model_id' => 'vendor/existing-null:free',
            'name' => 'Existing Null ReleasedAt',
            'accessible' => 'free',
            'status' => SourceStatus::published,
            'released_at' => null,
        ]);

        $payload = json_encode([
            'data' => [
                [
                    'id' => 'vendor/existing-null:free',
                    'name' => 'Existing Null ReleasedAt',
                    'created' => 1753164000,
                    'context_length' => 131072,
                    'architecture' => ['modality' => 'text->text'],
                    'pricing' => ['prompt' => '0', 'completion' => '0'],
                ],
                [
                    'id' => 'vendor/new-free:free',
                    'name' => 'New Free Model',
                    'created' => 1753164000,
                    'context_length' => 131072,
                    'architecture' => ['modality' => 'text->text'],
                    'description' => 'Fast free model',
                    'reasoning' => ['enabled' => true],
                    'supported_parameters' => ['tools', 'temperature'],
                    'pricing' => ['prompt' => '0', 'completion' => '0'],
                ],
                [
                    'id' => 'vendor/paid-model',
                    'name' => 'Paid Model',
                    'pricing' => ['prompt' => '0.001', 'completion' => '0.002'],
                ],
            ],
        ]);

        $mock = $this->createStub(OpenRouterClient::class);
        $mock->config = $this->container->get('clients')[OpenRouterClient::class];
        $mock->method('models')->willReturn(new Response(200, [], $payload));
        $this->container->add(OpenRouterClient::class, $mock);

        $dispatcher = $this->container->get(OpenRouterDispatcher::class);
        $this->assertTrue($dispatcher->dispatch());

        $results = $dispatcher->getResults();
        $this->assertCount(1, $results, 'В результаты должна попасть только действительно новая бесплатная модель');
        $this->assertSame('vendor/new-free:free', $results[0]['model_id']);
        $this->assertSame(131072, $results[0]['context_length']);
        $this->assertSame('text->text', $results[0]['modality']);

        // Проверяем, что новая модель сохранилась со статусом pending и released_at
        $created = OpenRouterModel::where('model_id', 'vendor/new-free:free')->first();
        $this->assertNotNull($created?->released_at, 'Поле released_at должно быть заполнено у новой модели');
        $this->assertSame(SourceStatus::pending, $created->status);
        $this->assertSame(1, $dispatcher->count());
        $this->assertCount(1, $dispatcher->pending());

        // Повторная синхронизация того же ответа должна вернуть 0 новых моделей, но pending-очередь сохраняется
        $this->assertTrue($dispatcher->dispatch());
        $this->assertCount(0, $dispatcher->getResults());
        $this->assertSame(1, $dispatcher->count());
    }

    #[TestDox('GetPendingModelsTool и MarkModelTool: читают pending из БД без синка и с sync=true, уважают limit и фиксируют published/skipped')]
    public function testGetPendingModelsAndMarkModelTools(): void
    {
        $mock = $this->createMock(OpenRouterClient::class);
        $mock->config = $this->container->get('clients')[OpenRouterClient::class];
        $mock->config['criteria']['limit'] = 1;
        $mock->expects($this->exactly(2))
            ->method('models')
            ->willReturnOnConsecutiveCalls(
                new Response(200, [], json_encode([
                    'data' => [
                        [
                            'id' => 'vendor/tool-model-1:free',
                            'name' => 'Tool Model 1',
                            'context_length' => 131072,
                            'architecture' => ['modality' => 'text->text'],
                            'pricing' => ['prompt' => '0', 'completion' => '0'],
                        ],
                        [
                            'id' => 'vendor/tool-model-2:free',
                            'name' => 'Tool Model 2',
                            'context_length' => 65536,
                            'architecture' => ['modality' => 'text->text'],
                            'pricing' => ['prompt' => '0', 'completion' => '0'],
                        ],
                    ],
                ])),
                null
            );

        $this->container->add(OpenRouterClient::class, $mock);

        $getTool = $this->container->get(GetPendingModelsTool::class);

        // sync=true: синхронизирует и отдаёт пачку с учётом limit=1
        $synced = json_decode($getTool->get(true), true);
        $this->assertSame('ok', $synced['status']);
        $this->assertCount(1, $synced['models']);

        // sync=false (по умолчанию): читает из БД без повторного HTTP-запроса к OpenRouter
        $fromDb = json_decode($getTool->get(), true);
        $this->assertSame('ok', $fromDb['status']);
        $this->assertCount(1, $fromDb['models']);
        $firstId = $fromDb['models'][0]['model_id'];

        // sync=true при сбое HTTP возвращает error
        $errJson = json_decode($getTool->get(true), true);
        $this->assertSame('error', $errJson['status']);

        $markTool = $this->container->get(MarkModelTool::class);
        $this->assertSame('success', $markTool->mark($firstId));
        $this->assertSame(SourceStatus::published, OpenRouterModel::where('model_id', $firstId)->first()->status);

        // Следующий вызов get() возвращает вторую оставшуюся модель из очереди pending
        $next = json_decode($getTool->get(), true);
        $this->assertCount(1, $next['models']);
        $secondId = $next['models'][0]['model_id'];
        $this->assertNotSame($firstId, $secondId);

        $this->assertSame('success', $markTool->mark($secondId, 'skipped'));
        $this->assertSame(SourceStatus::skipped, OpenRouterModel::where('model_id', $secondId)->first()->status);
        $this->assertSame('not found', $markTool->mark('vendor/unknown:free'));

        try
        {
            $markTool->mark($firstId, 'invalid');
            $this->fail('Ожидалось исключение ValueError при невалидном статусе');
        }
        catch(ValueError)
        {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $markTool->mark('');
    }

    #[TestDox('OpenRouter Client: переключается на резервный шлюз NAT64 при сбое первого и откатывается на прямой запрос, если все шлюзы недоступны')]
    public function testOpenRouterClientNat64FailoverAndDirectFallback(): void
    {
        $config = [
            'base_uri' => 'https://openrouter.ai/api/v1/',
            'nat64_ips' => ['2a01:4f8:c2c:123f:64::1', '2a00:1098:2b::1'],
            'timeout' => 2.0,
        ];

        $calls = [];
        $client = new class($config, $calls) extends OpenRouterClient
        {
            public function __construct(array $config, private array &$calls)
            {
                parent::__construct($config);
            }

            public function get($uri, array $options = []): ResponseInterface
            {
                $this->calls[] = $options['curl'][CURLOPT_RESOLVE][0] ?? 'direct';

                if(count($this->calls) === 1) throw new ConnectException('cURL error 28: Operation timed out after 10000 milliseconds for https://openrouter.ai/api/v1/'.$uri, new Request('GET', $uri));

                return new Response(200, [], '{"data":[]}');
            }
        };

        $client->setObserver($this->container->get(TelegramObserver::class));

        $response = $client->nat64();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['openrouter.ai:443:[2a01:4f8:c2c:123f:64::1]', 'openrouter.ai:443:[2a00:1098:2b::1]'], $calls);
    }
}
