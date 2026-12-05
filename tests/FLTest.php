<?php namespace Tests;

use App\Dispatchers\Source\FLDispatcher;
use App\Enums\SourceStatus;
use App\Models\FLOrder;
use App\Tools\FL\{GetPendingOrdersTool, MarkOrderTool, NotifyOrderTool};
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;
use Magistrale\Clients\{FLClient, TelegramClient};
use PHPUnit\Framework\Attributes\TestDox;
use Psr\Http\Message\ResponseInterface;
use ValueError;

class FLTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        $this->bootContainer();

        $this->capsule = $this->container->get(Capsule::class);
        $this->capsule->getConnection()->beginTransaction();
        FLOrder::query()->delete();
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

    #[TestDox('FLDispatcher и FLMixin: парсят HTML-каталог, дедуплицируют по project_id и hash, отсеивают мелкие задачи в status=skipped и возвращают только status=pending')]
    public function testFLDispatcherHtmlCatalogDeduplicationAndSmallTaskFiltering(): void
    {
        $existingTitle = 'Разработка CRM на Laravel';
        $existingBudget = '150 000 ₽';
        $existingPreview = 'Краткое превью существующего заказа';
        $existingHash = md5(mb_strtolower($existingTitle.'|'.$existingBudget.'|'.$existingPreview));

        FLOrder::create([
            'project_id' => 999,
            'hash' => md5('expired'),
            'title' => 'Устаревший заказ старше 30 дней',
            'link' => 'https://www.fl.ru/projects/999/old.html',
            'budget' => '100 000 ₽',
            'description' => 'Старый заказ',
            'status' => SourceStatus::skipped,
        ]);
        FLOrder::where('project_id', 999)->update(['created_at' => date('Y-m-d H:i:s', strtotime('-31 days'))]);

        FLOrder::create([
            'project_id' => 1001,
            'hash' => $existingHash,
            'title' => $existingTitle,
            'link' => 'https://www.fl.ru/projects/1001/crm.html',
            'budget' => $existingBudget,
            'description' => 'Полное описание существующего заказа',
            'status' => SourceStatus::skipped,
        ]);

        $initialHtml = '<html><head><meta name="csrf-token" content="test-csrf-123"></head><body></body></html>';
        $catalogHtml = '
            <div id="project-item1001">
                <a id="prj_name_1001" href="/projects/1001/crm.html">Разработка CRM на Laravel</a>
                <div class="b-post__price">180 000 ₽</div>
                <div class="b-post__txt">Краткое превью существующего заказа</div>
            </div>
            <div id="project-item1002">
                <a id="prj_name_1002" href="/projects/1002/crm-clone.html">Разработка CRM на Laravel</a>
                <div class="b-post__price">150 000 ₽</div>
                <div class="b-post__txt">Краткое превью существующего заказа</div>
            </div>
            <div id="project-item1003">
                <a id="prj_name_1003" href="/projects/1003/tiny-budget.html">Поправить верстку Битрикс</a>
                <div class="b-post__price">500 ₽</div>
                <div class="b-post__txt">Мелкая правка кнопки в шаблоне</div>
            </div>
            <div id="project-item1004">
                <a id="prj_name_1004" href="/projects/1004/short-desc.html">Доработка сайта на PHP</a>
                <div class="b-post__price">по договоренности</div>
                <div class="b-post__txt">Нужно быстро поправить баг</div>
            </div>
            <div id="project-item1005">
                <a id="prj_name_1005" href="/projects/1005/highload-laravel.html">Разработка B2B портала на Laravel и React</a>
                <div class="b-post__price">250 000 ₽</div>
                <div class="b-post__txt">Требуется опытный Full-Stack разработчик для создания B2B-платформы</div>
            </div>
        ';

        $shortDetailHtml = '<div id="projectp1004">Устранить мелкий баг в форме обратной связи на сайте.</div>';
        $fullDescription = str_repeat('Требуется спроектировать архитектуру базы данных PostgreSQL, реализовать личный кабинет дилера на Laravel 11 и React, настроить обмен с 1С и очередей в Redis. ', 3);
        $validDetailHtml = '<div id="projectp1005">'.$fullDescription.'</div>';

        $mock = $this->createMock(FLClient::class);
        $mock->config = $this->container->get('clients')[FLClient::class];
        $mock->expects($this->exactly(2))
            ->method('projects')
            ->willReturnOnConsecutiveCalls(
                new Response(200, [], $initialHtml),
                new Response(200, [], $catalogHtml)
            );
        $mock->expects($this->once())
            ->method('filter')
            ->with('test-csrf-123')
            ->willReturn(new Response(200, [], '{"result":true}'));
        $mock->expects($this->exactly(2))
            ->method('detail')
            ->willReturnCallback(fn(string $uri) => str_contains($uri, '1004') ? new Response(200, [], $shortDetailHtml) : new Response(200, [], $validDetailHtml));

        $this->container->add(FLClient::class, $mock);

        $dispatcher = $this->container->get(FLDispatcher::class);
        $this->assertTrue($dispatcher->dispatch());

        $results = $dispatcher->getResults();
        $this->assertCount(1, $results, 'Агенту должен возвращаться только 1 крупный новый оффер со статусом pending');
        $this->assertSame(1005, $results[0]['project_id']);
        $this->assertStringContainsString('PostgreSQL', $results[0]['description']);

        $this->assertNull(FLOrder::where('project_id', 999)->first(), 'Заказ старше 30 дней должен автоматически удаляться по TTL');
        $this->assertNull(FLOrder::where('project_id', 1002)->first(), 'Клон 1002 должен быть отсечен по совпадению hash без записи дубля');
        $this->assertSame(SourceStatus::skipped, FLOrder::where('project_id', 1003)->first()->status, 'Мелкий заказ за 500 ₽ должен сохраниться со статусом skipped');
        $this->assertSame(SourceStatus::skipped, FLOrder::where('project_id', 1004)->first()->status, 'Заказ с коротким описанием (<150 символов) должен сохраниться со статусом skipped');
        $this->assertSame(SourceStatus::pending, FLOrder::where('project_id', 1005)->first()->status, 'Целевой крупный заказ должен иметь status=pending');
        $this->assertSame(1, $dispatcher->count());
        $this->assertCount(1, $dispatcher->pending());
    }

    #[TestDox('GetPendingOrdersTool, фоллбек на RSS, NotifyOrderTool и MarkOrderTool: при сбое сессионного фильтра переключается на RSS, читает pending без синка и обновляет статус')]
    public function testGetPendingOrdersToolRssFallbackAndNotifyAndMarkTools(): void
    {
        $rssXml = '<?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0"><channel>
                <item>
                    <title><![CDATA[Интеграция 1С и Битрикс24 (Бюджет: 120 000 ₽)]]></title>
                    <link>https://www.fl.ru/projects/2001/integratsiya-bitrix.html</link>
                    <description><![CDATA[Разработка двустороннего обмена заказами и контрагентами по REST API]]></description>
                </item>
                <item>
                    <title><![CDATA[Дизайн логотипа для кофейни (Бюджет: 15 000 ₽)]]></title>
                    <link>https://www.fl.ru/projects/2002/logo.html</link>
                    <description><![CDATA[Нарисовать векторный логотип в Illustrator]]></description>
                </item>
            </channel></rss>';

        $detail2001 = '<div id="projectp2001">'.str_repeat('Полное техническое задание на разработку нестандартного модуля обмена 1С:УТ и коробочного Битрикс24 с очередями и обработкой конфликтов ИНН. ', 3).'</div>';

        $client = new class($this->container->get('clients')[FLClient::class], $rssXml, $detail2001) extends FLClient
        {
            private int $rssCalls = 0;

            public function __construct(array $config, private string $rssXml, private string $detailHtml)
            {
                parent::__construct($config);
            }

            public function get($uri, array $options = []): ResponseInterface
            {
                if($uri === 'projects/') return new Response(503);

                if($uri === 'rss/all.xml') return ++$this->rssCalls === 1 ? new Response(200, [], $this->rssXml) : new Response(502);

                return new Response(200, [], $this->detailHtml);
            }
        };

        $sentHtml = '';
        $tgMock = $this->createStub(TelegramClient::class);
        $tgMock->config = $this->container->get('clients')[TelegramClient::class];
        $tgMock->method('notify')->willReturnCallback(function(string $text) use (&$sentHtml): Response
        {
            $sentHtml = $text; return new Response(200, [], '{"ok":true}');
        });

        $this->container->add(FLClient::class, $client);
        $this->container->add(TelegramClient::class, $tgMock);

        $tool = $this->container->get(GetPendingOrdersTool::class);
        $ok = json_decode($tool->get(true), true);
        $this->assertSame('ok', $ok['status']);
        $this->assertCount(1, $ok['orders']);
        $this->assertSame(2001, $ok['orders'][0]['project_id']);
        $this->assertSame('120 000 ₽', $ok['orders'][0]['budget']);

        // Без флага sync читает pending напрямую из БД (без повторного HTTP-вызова RSS)
        $fromDb = json_decode($tool->get(), true);
        $this->assertSame('ok', $fromDb['status']);
        $this->assertCount(1, $fromDb['orders']);
        $this->assertSame(2001, $fromDb['orders'][0]['project_id']);

        $err = json_decode($tool->get(true), true);
        $this->assertSame('error', $err['status']);

        $notifyTool = $this->container->get(NotifyOrderTool::class);
        $this->assertSame('success', $notifyTool->notify([
            'match' => 85,
            'title' => 'Интеграция 1С и Битрикс24',
            'link' => 'https://www.fl.ru/projects/2001/integratsiya-bitrix.html',
            'rate' => '🟢 Выгодно (~40ч)',
            'summary' => 'Прямое попадание в стек Битрикс24 и 1С.',
            'budget' => '120 000 ₽',
            'proposal' => 'Здравствуйте! Готов реализовать обмен <REST>.',
        ]));
        $this->assertStringContainsString('<b>💼 Новый заказ на FL.ru — совпадение 85%</b>', $sentHtml);
        $this->assertStringContainsString('<pre>Здравствуйте! Готов реализовать обмен &lt;REST&gt;.</pre>', $sentHtml);

        $markTool = $this->container->get(MarkOrderTool::class);
        $this->assertSame('success', $markTool->mark(2001));
        $this->assertSame(SourceStatus::published, FLOrder::where('project_id', 2001)->first()->status);

        $this->assertSame('success', $markTool->mark(2001, 'skipped'));
        $this->assertSame(SourceStatus::skipped, FLOrder::where('project_id', 2001)->first()->status);
        $this->assertSame('not found', $markTool->mark(999999));

        try
        {
            $markTool->mark(2001, 'invalid');
            $this->fail('Ожидалось исключение ValueError при невалидном статусе');
        }
        catch(ValueError)
        {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $markTool->mark(0);
    }
}
