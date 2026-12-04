# MCP Telegram Editor 🐘

ИИ-ориентированный MCP-сервер (Model Context Protocol, `mcp/sdk 0.10`) на базе PHP-фреймворка **Microbe** (**PHP 8.6**), предназначенный для автоматизации управления Telegram-каналами и автономного мониторинга внешних источников данных (OpenRouter, FL.ru, HH.ru) через AI-агентов и встроенный менеджер очереди в Redis.

Проект спроектирован с учётом жёстких лимитов VPS (`memory_limit=128M`, `max_execution_time=300`, 1 vCPU), принципов SOLID, лаконичности кода и полного покрытия бизнес-логики тестами (`34 tests, 311 assertions`, PHPUnit 13.4).

---

## 🧬 Архитектура проекта

Проект построен на трёхслойной модульной архитектуре (**PHP 8.6 / Symfony 8.2 / Eloquent 13 / League Container 5.2 / League Route 7 / Plates 3.6**):

* **Слои (`Framework` / `Magistrale` / `App`)**:
  * `src/Framework/` — базовое ядро фреймворка Microbe (HTTP/CLI-рантайм, роутинг `POST`/`DELETE`/`OPTIONS`, провайдеры с O(1) картой, инфлекторы на `WeakMap`).
  * `src/Magistrale/` — переиспользуемый инфраструктурный слой (клиенты API, драйверы AI-агентов, PSR-16 кэш и распределённые Redis-локи, менеджер очереди и cron-планировщик, система миграций, миксины, хелперы, колбэки, наблюдатели и операторы; **0 зависимостей от `App\`**).
  * `src/App/` — прикладная бизнес-логика проекта (контроллер MCP, диспетчеры Telegram, источников и суточного отчёта, `TelegramObserver`, модели Eloquent, прикладные миксины на `Dom\HTMLDocument` / `SimpleXMLElement`, операторы и 15 MCP-инструментов).
* **DI-Контейнер (`League\Container`)**: Полная поддержка auto-wiring, ленивых `BootableServiceProviderInterface`-провайдеров (`AgentProvider`, `CallbackProvider`, `ClientProvider`, `DatabaseServiceProvider`, `McpServiceProvider`, `RedisProvider`, `TemplateProvider`) и инфлекторов (`MixinInflector`, `CallbackInflector`, `ObserverInflector`, `SourceInflector` с нативным `instanceof`-поиском через `array_find()`).
* **Модульные определения (`definitions/*.php`)**: Все 14 конфигураций (`agents`, `clients`, `commands`, `database`, `dependencies`, `helpers`, `mcp`, `mixins`, `observers`, `operators`, `queue`, `redis`, `sources`, `template`) разнесены по отдельным файлам и автоматически собираются в `config/definitions.php`.
* **Трёхуровневая формула декомпозиции (`MacroableInterface` → `OperableInterface` → `Abstract*`)**:
  1. **Миксины (`*Mixin.php`)** — работа с «сырыми» данными (`Dom\HTMLDocument`, `SimpleXMLElement`, `array_any()`, pipe `|>`, `mb_trim()`, экранирование, `ingest()`, `prepare()`).
  2. **Колбэки, Хелперы и Операторы (`CallbackInterface` / `OperatorInterface`)** — операционные конвейеры (`pipe`) и переиспользуемые хелперы (`ArrayHelper` `'array.get'`, `RedisOperator` `'redis.encode'`, `ScheduleOperator` `'schedule.resolve'`/`'schedule.due'`, `MigrateOperator`, `FLOperator`, `HHOperator`).
  3. **Абстракции и Классы (`Abstract*`, `*Dispatcher`, `*Observer`)** — общий конструктор и `setCallback()` вынесены в `Abstract*`, а дочерние классы исполняют конвейер в едином контуре `try / catch(Throwable $e)` с уведомлением наблюдателя (`$this->observer->update($e)`).
* **Шаблонизатор (`TemplateProvider` + `league/plates`)**: Автоэкранирование строковых переменных через `$template->e()` и шаблоны `storage/app/templates/*.plate.php` (`fl`, `hh`, `report`, `exception`, `migration`).
* **Система наблюдателей (`ObservableInterface` & `ObserverInterface`)**: Инфлектор `ObserverInflector` автоматически подключает `TelegramObserver` к клиентам источников, диспетчерам, командам и инструментам `NotifyTool`, `NotifyOrderTool`, `NotifyVacancyTool`.
* **База данных**: Автономный Eloquent (`Capsule\Manager`) поверх PostgreSQL с пакетной идемпотентной вставкой `QueryMixin::ingest()` / `EloquentMixin::ingest()` (`INSERT ... ON CONFLICT DO NOTHING RETURNING`).
* **Кэш и распределённые блокировки (`CacheInterface` PSR-16 + `RedisProvider` + `RedisOperator`)**: Легковесный клиент поверх прямого TCP-сокета (протокол RESP с рекурсивным чтением массивов `*`), нативным `array_all()` в `setMultiple()` и защищённым `#[NoDiscard]` методом `locked()` (`SET key 1 NX EX ttl`).
* **Сетевые клиенты (`Magistrale\Clients`)**:
  * `AbstractClient` — базовый клиент поверх `GuzzleHttp\Client` (`ObservableInterface`), автоматически перехватывающий сетевые сбои и не-200 ответы в `resolve()` с уведомлением `TelegramObserver` и возвратом `null` для перехода на фоллбек.
  * `TelegramClient` — поддержка Telegram Bot API 10.3 (`sendRichMessage` и `editMessageText` с `rich_message`), личных уведомлений админу (`notify()`) и SOCKS5-проксирования.
  * `OpenRouterClient` — HTTP-клиент с автоматическим failover по публичным NAT64 IPv6-шлюзам.
  * `FLClient` — HTTP-клиент для FL.ru (сессионный AJAX-фильтр проектов с cookie-jar и фоллбэком на RSS).
  * `HHClient` — HTTP-клиент для HH.ru (парсинг `HH-Lux-InitialState` из HTML-каталога и фоллбэк на RSS).
* **Драйверы AI-агентов (`Magistrale\Agents` + `AgentProvider`)**: Абстракция запуска внешних AI-агентов (`AgyAgent`, `HermesAgent`) с выбором модели на уровне источника в `definitions/commands.php`, эфемерной изоляцией `HOME` (`/tmp/agy-home-{source}`), `--print-timeout 1200s` и гарантированной очисткой в `finally`.

---

## 🛠️ Доступные MCP-инструменты (15)

| Инструмент | Параметры | Тип | Описание |
|---|---|---|---|
| `ping` | `message` | `string` | Проверка связи с MCP-сервером. Возвращает `'pong: {message}'`. |
| `publish` | `post` | `string` | Публикует Rich HTML-пост в Telegram-канал (`sendRichMessage`). Сохраняет `message_id` и текст в БД. |
| `notify` | `message` | `string` | Отправляет личное Rich HTML-уведомление администратору (`TELEGRAM_ADMIN_ID`) через `TelegramObserver`. |
| `delete` | `messageId` | `integer` | Удаляет сообщение из Telegram-канала по его идентификатору и очищает запись в БД. |
| `delete_by_text` | `text` | `string` | Находит пост в БД по подстроке текста (регистронезависимый `ILIKE`) и удаляет его из Telegram-канала и БД. |
| `edit` | `messageId`, `text` | `integer`, `string` | Редактирует текст опубликованного сообщения в Telegram (`editMessageText` с `rich_message`) и синхронизирует его в локальной БД (`updateOrCreate`). |
| `search_posts` | `query` | `string` | Ищет опубликованные посты в локальной БД по ключевому слову/подстроке и возвращает JSON (`message_id`, `text`). |
| `check_new_models` | — | — | Синхронизирует бесплатные модели OpenRouter с БД и возвращает JSON с новыми неопубликованными моделями. |
| `mark_published` | `modelId` | `string` | Помечает модель OpenRouter как опубликованную (`published = true`) в БД по её `model_id`. |
| `check_new_orders` | — | — | Синхронизирует заказы FL.ru с БД, отсеивает мелкие задачи/стоп-слова и возвращает JSON с новыми заказами (`published IS NULL`). |
| `notify_order` | `payload` | `array` | Рендерит карточку заказа FL.ru по шаблону `storage/app/templates/fl.plate.php` (с оценкой, ставкой и текстом отклика) и отправляет админу в Telegram. |
| `mark_order` | `projectId`, `published` | `integer`, `bool` | Помечает заказ FL.ru в БД по его `project_id` как отправленный (`true`) или отклонённый (`false`). |
| `check_new_vacancies` | — | — | Синхронизирует вакансии HH.ru с БД, объединяет мультирегиональные клоны, отсеивает короткие/стоп-слова и возвращает JSON (`published IS NULL`). |
| `notify_vacancy` | `payload` | `array` | Рендерит карточку вакансии HH.ru по шаблону `storage/app/templates/hh.plate.php` (с окладом, адресом, графиком и сопроводительным письмом) и отправляет админу в Telegram. |
| `mark_vacancy` | `vacancyId`, `published` | `integer`, `bool` | Помечает вакансию HH.ru в БД по её `vacancy_id` как отправленную (`true`) или отклонённую (`false`). |

---

## 🔧 Как реализованы Tools и HTTP-транспорт

Любой PHP-класс в `src/App/Tools/` становится MCP-инструментом через регистрацию в [`definitions/mcp.php`](definitions/mcp.php). `McpServiceProvider` читает определение, собирает `Mcp\Server\Server` через `Mcp\Server\Builder` (с `FileSessionStore` и `->withoutModernEra()`) и автоматически разрешает зависимости тулов из DI-контейнера.

HTTP-маршруты в [`routes/web.php`](routes/web.php) принимают `POST` (JSON-RPC 2.0), `DELETE` (закрытие и удаление файловой MCP-сессии в `StreamableHttpTransport`) и `OPTIONS` (CORS preflight `204`).

---

## ⚙️ Диспетчеры, Наблюдатели, Операторы и Миксины

### 🔔 Наблюдатели (`App\Observers` + `TelegramMixin::prepare()`)

| Класс | Описание |
|---|---|
| `AbstractObserver` | Базовый класс наблюдателя (`ObserverInterface`, `MacroableInterface`, `OperableInterface`). Регистрирует конвейер `observer.notify` (`prepare` → `client->notify`). |
| `TelegramObserver` | Отправляет карточки исключений (`exception.plate.php`), карточки заказов/вакансий (`fl.plate.php`, `hh.plate.php`), суточный отчёт (`report.plate.php`) и прямые уведомления (`NotifyTool`) в личный чат администратора (`TELEGRAM_ADMIN_ID`). |

### 📦 Telegram-диспетчеры (`App\Dispatchers\Telegram` + `TelegramMixin`)

| Диспетчер | Описание |
|---|---|
| `AbstractDispatcher` | Базовый класс (`MacroableInterface`). Выполняет HTTP-запрос к Telegram API, проверяет статус и логирует ответ. Подключает `TelegramMixin` (`decode()`, `escape()`, `messageId()`). |
| `PublishDispatcher` | Отправляет сообщение через `publish()` (`sendRichMessage`). После успеха сохраняет запись (`message_id`, `text`) в таблицу `telegram_posts`. |
| `DeleteDispatcher` | Удаляет сообщение через `remove()` по его `message_id` и удаляет запись из `telegram_posts`. |
| `DeleteByTextDispatcher` | Ищет последний пост в `telegram_posts` по экранированной подстроке текста (`ILIKE` с триграммным GIN-индексом) и вызывает `DeleteDispatcher`. |
| `EditDispatcher` | Редактирует сообщение через `edit()` (`editMessageText`) по его `message_id` и синхронизирует запись в `telegram_posts` через `updateOrCreate`. |
| `SearchPostsDispatcher` | Ищет до 10 последних постов в `telegram_posts` по подстроке (`ILIKE`) и возвращает результаты через `ResultInterface`. |

### 📦 Диспетчеры источников и отчётности (`App\Dispatchers\Source`)

| Диспетчер | Миксин / Оператор | Описание |
|---|---|---|
| `OpenRouterDispatcher` | `EloquentMixin::ingest()` | Запрашивает модели OpenRouter (`nat64()` с фоллбеком на `models()`), фильтрует бесплатные через колбэк `openrouter.free` и атомарно вставляет новые через `ON CONFLICT DO NOTHING RETURNING`. |
| `FLDispatcher` | `FLMixin`, `FLOperator` | Забирает заказы FL.ru через AJAX-фильтр (`fetch.native`, `Dom\HTMLDocument`) или RSS (`fetch.rss`, `SimpleXMLElement`), дедуплицирует через `FLOrder::ingest()`, фильтрует бюджет/стоп-слова и догружает полное ТЗ (`published IS NULL`). |
| `HHDispatcher` | `HHMixin`, `HHOperator` | Забирает вакансии HH.ru из `HH-Lux-InitialState` (`fetch.native`, `Dom\HTMLDocument`) или RSS (`fetch.rss`), склеивает мультирегиональные клоны в `address`, фильтрует стоп-слова/короткие описания и сохраняет кандидатов (`published IS NULL`). |
| `ReportDispatcher` | `TelegramObserver` | Агрегирует 24-часовую воронку (`total` / `published`) по всем источникам из БД и отправляет сводный отчёт админу по шаблону `report.plate.php`. |

### 📬 Менеджер очереди и планировщик (`Magistrale\Dispatchers\Queue` + `QueueMixin` + `ScheduleOperator`)

| Диспетчер | CLI-флаг | Описание |
|---|---|---|
| `WorkDispatcher` | `--work` | Проверяет расписания из `definitions/queue.php` через конвейер `ScheduleOperator` (`schedule.resolve` → `schedule.due` на `dragonmantank/cron-expression` с поддержкой строк, композитных массивов, шаблонов и `QUEUE_TIMEZONE`), ставит новые задачи в FIFO-список Redis с O(1) дедупликацией (`QueueMixin`) и выполняет их строго последовательно без наложения процессов `agy` в RAM. |
| `StatusDispatcher` | `--status` | Выводит статус очереди (активна / на паузе), текущую активную задачу и список ожидающих. |
| `SwitchDispatcher` | `--switch` | Переключает состояние паузы очереди в Redis. |
| `RemoveDispatcher` | `--remove="cmd"` | Удаляет конкретную задачу из очереди ожидания (`LREM`). |
| `ClearDispatcher` | `--clear` | Полностью очищает список ожидающих задач в Redis. |

### 🗄️ Миграционные диспетчеры (`Magistrale\Dispatchers\Migration` + `MigrateOperator`)

| Диспетчер | CLI-флаг | Описание |
|---|---|---|
| `UpDispatcher` | `--up` | Накатывает все неприменённые миграции из `database/migrations/`, разбивая их на батчи. |
| `DownDispatcher` | `--down[=target]` | Откатывает миграции: `null` — последний батч, `all` — все, `{id}` — конкретная миграция по ID. |
| `CreateDispatcher` | `--new=Name` | Создаёт новый файл-шаблон миграции в `database/migrations/` по имени в `snake_case` (через `migration.plate.php`). |

---

## 🗃️ База данных

### Модели (Eloquent)

| Модель | Таблица | Первичный ключ | Поля | Описание |
|---|---|---|---|---|
| `Magistrale\Models\Migration` | `migrations` | `id` | `id`, `migration`, `batch` | История выполненных миграций БД. |
| `App\Models\TelegramPost` | `telegram_posts` | `id` | `id`, `message_id`, `text`, `timestamps` | Локальная копия опубликованных постов Telegram-канала. |
| `App\Models\OpenRouterModel` | `openrouter_models` | `id` | `id`, `model_id`, `name`, `accessible`, `context_length`, `modality`, `published`, `released_at`, `timestamps` | Реестр бесплатных моделей OpenRouter. |
| `App\Models\FLOrder` | `fl_orders` | `project_id` | `project_id`, `hash`, `title`, `link`, `budget`, `description`, `published`, `timestamps` | Реестр заказов FL.ru (`published`: `null` — ожидает оценки агента, `true` — отправлен в бота, `false` — отсеян). |
| `App\Models\HHVacancy` | `hh_vacancies` | `vacancy_id` | `vacancy_id`, `hash`, `title`, `company`, `address`, `schedule` (`hh_schedule[]`), `link`, `salary`, `description`, `published`, `timestamps` | Реестр вакансий HH.ru с мультирегиональным `address` и массивом форматов работы. |

---

## 🚀 CLI — Миграции, Мониторинг, Отчёты и Очередь

### Миграции БД (`db:migrate`)
```bash
docker exec mcp-telegram-editor php bin/console.php db:migrate --up
docker exec mcp-telegram-editor php bin/console.php db:migrate --down
docker exec mcp-telegram-editor php bin/console.php db:migrate --down=all
docker exec mcp-telegram-editor php bin/console.php db:migrate --down=3
docker exec mcp-telegram-editor php bin/console.php db:migrate --new=TableName
```

### Мониторинг внешних источников и суточный отчёт (`source:monitor`, `source:report`)
Привязка драйвера и модели задаётся в [`definitions/commands.php`](definitions/commands.php) (`openrouter` → `gemini-4-neon-xhigh`, `fl` и `hh` → `gemini-4-hydrogen-xhigh`):
```bash
docker exec mcp-telegram-editor php bin/console.php source:monitor --openrouter
docker exec mcp-telegram-editor php bin/console.php source:monitor --fl
docker exec mcp-telegram-editor php bin/console.php source:monitor --hh
docker exec mcp-telegram-editor php bin/console.php source:report --daily
```

### Менеджер очереди и расписаний (`queue:manager`)
Расписание в [`definitions/queue.php`](definitions/queue.php) (`timezone` из `QUEUE_TIMEZONE`, по умолчанию `Asia/Yekaterinburg`): `openrouter` (`0 */6 * * *`), `fl` и `hh` (шаблон `weekdays`: `@hourly`, `*/30 6-22 * * *`, `*/15 9-17 * * 1-5`), `report --daily` (`0 18 * * *`).
```bash
docker exec mcp-telegram-editor php bin/console.php queue:manager --work
docker exec mcp-telegram-editor php bin/console.php queue:manager --status
docker exec mcp-telegram-editor php bin/console.php queue:manager --switch
docker exec mcp-telegram-editor php bin/console.php queue:manager --remove="source:monitor --fl"
docker exec mcp-telegram-editor php bin/console.php queue:manager --clear
```

---

## 🧪 Тестирование

Все тесты запускаются внутри контейнера через PHPUnit 13.4 на PHP 8.6 (`34 tests, 311 assertions`, 0 warnings/deprecations):

```bash
docker exec mcp-telegram-editor vendor/bin/phpunit --testdox
```

| Группа тестов | Что проверяется |
|---|---|
| `Application` | Загрузка всех модульных определений `definitions/*.php`, `TemplateProvider`, `MixinInflector` и `AggregateProvider`. |
| `Http` | Preflight `OPTIONS` (`204`), закрытие MCP-сессий `DELETE /` без дублирования маршрутов `OPTIONS`, CORS и middleware (`Credentials`, `Profiler`). |
| `DatabaseMigration` | Подключение к PostgreSQL, `UpDispatcher`, `DownDispatcher` (батчи, ID, `all`, защита от невалидных целей) и `CreateDispatcher`. |
| `Telegram` | Все 7 инструментов Telegram (`publish`, `notify`, `edit`, `delete`, `delete_by_text`, `search_posts`, `ping`), `TelegramObserver`, откат транзакций и экранирование `%`/`_` в `ILIKE`. |
| `OpenRouter` | `OpenRouterDispatcher` (`ingest()`), `CheckNewModelsTool`, `MarkPublishedTool` и NAT64 IPv6 failover в `OpenRouterClient`. |
| `FL` | `FLDispatcher`, `FLOperator`, `FLMixin` (`Dom\HTMLDocument` + `SimpleXMLElement`), дедупликация по `project_id`/`hash`, отсев мелких задач, RSS-фоллбэк, `CheckNewOrdersTool`, `NotifyOrderTool`, `MarkOrderTool`. |
| `HH` | `HHDispatcher`, `HHOperator`, `HHMixin` (`HH-Lux-InitialState` через `Dom\HTMLDocument`, склейка `address`, `hh_schedule[]`), RSS-фоллбэк, `CheckNewVacanciesTool`, `NotifyVacancyTool`, `MarkVacancyTool`. |
| `SourceMonitor` | PSR-16 `CacheInterface` + `RedisOperator`, атомарные локи (`SET NX EX`), жизненный цикл эфемерного `HOME` в `AgyAgent`, проброс моделей из `AgentProvider`, `SourceMonitorCommand` и `source:report --daily`. |
| `Queue` | `ScheduleOperator` (`schedule.resolve` / `schedule.due` для строк, композитов массивов, шаблонов и `timezone` на `dragonmantank/cron-expression`), `QueueMixin` (дедупликация `push()`, `pending()`, `state()`), чтение RESP-массивов, управление (`--status`/`--switch`/`--remove`/`--clear`) и последовательное FIFO-выполнение в `WorkDispatcher`. |

---

## 📁 Структура проекта

```
├── .agents/
│   └── skills/                 # Скиллы AI-агента (developer-profile, source-monitor, telegram_editor_strategy)
├── bin/                        # CLI-вход (console.php)
├── bootstrap/                  # Сборка контейнера (machine.php)
├── config/                     # Агрегаторы определений, провайдеров и инфлекторов
├── database/
│   └── migrations/             # Файлы миграций БД
├── definitions/                # 14 модульных конфигов (agents, clients, commands, database, dependencies, helpers, mcp, mixins, observers, operators, queue, redis, sources, template)
├── docs/
│   └── CODE_STYLE.md           # Правила архитектуры и форматирования кода
├── public/                     # HTTP-вход MCP-сервера (index.php)
├── routes/                     # Маршруты HTTP (web.php: POST, DELETE, OPTIONS)
├── storage/
│   └── app/templates/          # Plates-шаблоны (exception, fl, hh, migration, report)
├── src/
│   ├── App/
│   │   ├── Controllers/        # McpController
│   │   ├── Dispatchers/
│   │   │   ├── Source/         # AbstractDispatcher, OpenRouterDispatcher, FLDispatcher, HHDispatcher, ReportDispatcher
│   │   │   └── Telegram/       # AbstractDispatcher, PublishDispatcher, DeleteDispatcher, DeleteByTextDispatcher, EditDispatcher, SearchPostsDispatcher
│   │   ├── Inflectors/         # SourceInflector
│   │   ├── Middlewares/        # CorsDecoratorMiddleware, CredentialsMiddleware, ProfilerMiddleware
│   │   ├── Mixins/             # AbstractMixin, FLMixin, HHMixin, TelegramMixin
│   │   ├── Models/             # TelegramPost, OpenRouterModel, FLOrder, HHVacancy, TestRecord
│   │   ├── Observers/          # AbstractObserver, TelegramObserver
│   │   ├── Operators/          # AbstractOperator, FLOperator, HHOperator
│   │   ├── Strategies/         # McpJsonStrategy
│   │   └── Tools/              # 15 MCP-инструментов (Mcp/, Telegram/, OpenRouter/, FL/, HH/)
│   ├── Cli/
│   │   ├── Commands/           # AbstractCommand, HelloWorldCommand, MigrateCommand, QueueManagerCommand, SourceMonitorCommand, SourceReportCommand
│   │   ├── Console/            # SymfonyConsole
│   │   └── Providers/          # ServiceProvider
│   ├── Framework/              # Ядро фреймворка Microbe
│   └── Magistrale/
│       ├── Agents/             # AbstractAgent, AgyAgent, HermesAgent
│       ├── Clients/            # AbstractClient, TelegramClient, OpenRouterClient, FLClient, HHClient
│       ├── Contracts/          # Контракты инфраструктуры (включая PSR-16 CacheInterface)
│       ├── Dispatchers/
│       │   ├── Migration/      # AbstractDispatcher, UpDispatcher, DownDispatcher, CreateDispatcher
│       │   └── Queue/          # AbstractDispatcher, WorkDispatcher, StatusDispatcher, SwitchDispatcher, RemoveDispatcher, ClearDispatcher
│       ├── Helpers/            # ArrayHelper
│       ├── Inflectors/         # AbstractInflector, CallbackInflector, MixinInflector, ObserverInflector
│       ├── Logging/            # ConsoleLogger, StderrLogger
│       ├── Mixins/             # CommandMixin, EloquentMixin, QueryMixin, QueueMixin
│       ├── Models/             # Migration
│       ├── Operators/          # MigrateOperator, RedisOperator, ScheduleOperator
│       ├── Providers/          # AgentProvider, CallbackProvider, ClientProvider, DatabaseServiceProvider, McpServiceProvider, RedisProvider, TemplateProvider
│       └── Traits/             # MacroableTrait, ObservableTrait, OperableTrait
├── tests/                      # Тесты PHPUnit 13.4 (34 теста, 311 проверок)
├── _ide_helper.php             # Стабы для IDE (Intelephense)
├── Dockerfile                  # php:8.6-cli-alpine + composer:2.11 + mbstring/pdo_pgsql/zip
├── docker-compose.yml
└── .env.example
```
