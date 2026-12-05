# AGENTS.md — Руководство по архитектуре и протокол разработки

> Данный файл является глобальной инструкцией по разработке для ИИ-агентов в этом репозитории. Здесь зафиксированы правила взаимодействия, жесткие технические ограничения сервера и архитектурные решения.

---

## 🧬 Архитектурный фундамент (Microbe Framework & php-mcp-server)

Этот проект построен на базе фреймворка **Microbe** и является наследником проекта **php-mcp-server**. 
**КРИТИЧЕСКОЕ ТРЕБОВАНИЕ ДЛЯ АГЕНТОВ:** Перед началом любой работы вы обязаны изучить и строго соблюдать правила этих родительских проектов:
1. 👉 **[Правила Microbe Framework](https://github.com/EgorBaklach/Microbe/blob/main/AGENTS.md)**
2. 👉 **[Правила php-mcp-server](https://github.com/EgorBaklach/php-mcp-server/blob/main/AGENTS.md)**

---

## 🤝 Протокол работы (Step-by-Step & Discussion-First)

Перед внесением любых изменений в код:
1. **Анализ идеи**: Изучить шаг, предложенный пользователем.
2. **Оценка ресурсов**: Оценить риски потребления RAM/CPU, OOM (Out of Memory) и параллельной нагрузки.
3. **Обсуждение**: Предложить оптимизированное решение и обсудить его с пользователем.
4. **Интеграция**: Приступать к коду и тестам только после явного одобрения.
5. **Снапшот после правок**: Сразу после внесения любых изменений в файлы (и прогона тестов) агент обязан вычитать изменённые файлы (`read_file`), чтобы зафиксировать актуальный снапшот в контексте перед возможными ручными правками пользователя в IDE.
6. **Git и Коммиты**: Запрещено делать автоматические коммиты и пуши в удаленный репозиторий. Все изменения должны оставаться в рабочей копии, чтобы пользователь видел diff. Коммиты и отправка (push) — строго по явному запросу!

> [!IMPORTANT]
> **РЕЖИМ ОБСУЖДЕНИЯ И ПЛАНИРОВАНИЯ:**
> Если пользователь **не написал** слово подтверждения, агент обязан оставаться исключительно в фазе планирования и аргументации. Запрещено модифицировать файлы до согласования.
>
> *Исключение*: Если пользователь пишет слово **"подтверждаю"** (или **"confirm"**), агент может пропустить шаги 1–3 и сразу перейти к реализации.

---

## ⚡ Технические лимиты сервера (VPS ~1GB RAM, 1 vCPU)

* **Ограничение памяти и времени выполнения**: Лимиты PHP в Docker-контейнере (`Dockerfile`, `php:8.6-cli-alpine`) жестко заданы в `memory_limit=128M` и `max_execution_time=300` (5 минут для встроенного HTTP-сервера `php -S`).
* **Потоковая обработка**: Запрещено загружать большие выборки из БД в память целиком. Всегда использовать PHP-генераторы (`yield`), курсоры БД (`cursor()`) и постраничную обработку (`chunk()`).
* **Скрапинг и сеть**: Все сетевые запросы должны иметь жесткие тайм-ауты (timeout <= 10s).
* **Однопоточность**: Запрещено использовать многопоточность или запускать тяжелые процессы без лимитов памяти.

---

## 🎨 Архитектура и Стиль кода (OOP & SOLID)

Полные правила проектирования, принципы написания чистого кода (отказ от лишних переменных, вынос нетривиальных проверок в миксины, лаконичность) и строгие стандарты форматирования (переносы скобок, отсутствие пробелов после управляющих конструкций, порядок и двойные отступы атрибутов класса, однострочники до 220 символов) вынесены в отдельный документ.

👉 **[Ознакомиться со стилем кода (docs/CODE_STYLE.md)](docs/CODE_STYLE.md)**

* **Окружение**: Для получения переменных окружения запрещено использовать глобальный массив `$_ENV`. Всегда используйте функцию `getenv()`.
* **Строгое разделение `Magistrale` и `App`**: В `src/Magistrale/` размещаются исключительно переиспользуемые и инфраструктурные реализации (запрещено любое упоминание неймспейса `App\`). Вся прикладная бизнес-логика проекта размещается в `src/App/`.
* **Модульные определения (`definitions/*.php`)**: Все конфигурации сервисов, агентов, CLI-команд, миксинов, хелперов, операторов, клиентов и MCP-инструментов разнесены по тематическим файлам в корневой директории `definitions/` и автоматически собираются в `config/definitions.php` через `Glob::glob('definitions/*.php')`.
* **Система миксинов (`Magistrale\Mixins` и `App\Mixins`)**: Неочевидные технические проверки и низкоуровневые преобразования выносятся в классы-миксины (`MixinInterface`) в `src/Magistrale/Mixins/*Mixin.php` и `src/App/Mixins/*Mixin.php` и подключаются к целевым классам (`MacroableInterface`) через `Magistrale\Inflectors\MixinInflector` и карту `definitions/mixins.php`. При создании новых миксинов или добавлении в них обратных обращений к целевому инстансу (`$this` / `static`) обязательно синхронно пополнять `_ide_helper.php` (`@method`-аннотациями для целевого класса).
* **Система операторов и хелперов (`OperatorInterface`)**: Как предметные операторы (`definitions/operators.php`), так и переиспользуемые хелперы (`definitions/helpers.php`, например `Magistrale\Helpers\ArrayHelper` для точечной нотации `'array.get'`) реализуют единый контракт `Magistrale\Contracts\OperatorInterface` и автоматически подключаются в `CallbackInterface` целевого объекта через `CallbackInflector` и магию `AbstractInflector::__call()`.

---

## 🗄️ Слой базы данных (PostgreSQL & Standalone Eloquent)

* **Подключение**: Настраивается лениво через `DatabaseServiceProvider` (`Capsule\Manager`, автоматическое подключение `QueryMixin` и `EloquentMixin` из `definitions/database.php`).
* **Ограничения Eloquent**: При выборках обязательно использовать `select()` для ограничения полей, а методы `get()` заменять на `cursor()` или `chunk()` для экономии оперативной памяти (лимит `128M`).

---

## 🚀 CLI-команды: Миграции, Мониторинг источников и Менеджер очереди

Все консольные команды наследуют `Cli\Commands\AbstractCommand`, который лениво инициализируется в `SymfonyConsole::get()` (после легковесной регистрации через `SymfonyConsole::inset()` с удалением из карты ленивых ссылок при первом разрешении), автоматически подключает опции и Redis-локи из `definitions/commands.php` через `ArrayHelper` и работает с аргументами через `CommandMixin` (`hasOption()`, `getOption()`).

### 1. Система миграций (`db:migrate`)
```bash
docker exec mcp-telegram-editor php bin/console.php db:migrate --up
docker exec mcp-telegram-editor php bin/console.php db:migrate --down
docker exec mcp-telegram-editor php bin/console.php db:migrate --new=TableName
```
* **Диспетчеры**: `UpDispatcher`, `DownDispatcher` и `CreateDispatcher` (`src/Magistrale/Dispatchers/Migration/`), наследующие `AbstractDispatcher` с подключённым `MigrateOperator`.
* **Модель Migration**: История миграций хранится в БД и управляется через Eloquent модель `Magistrale\Models\Migration` с полями `id`, `migration`, `batch`.
* **Файловая система и логирование**: Используется `symfony/filesystem` и единый `ConsoleLoggerInterface` (`ConsoleLogger`).

### 2. Мониторинг внешних источников и сводный отчёт (`source:monitor`, `source:report`)
```bash
docker exec mcp-telegram-editor php bin/console.php source:monitor --openrouter
docker exec mcp-telegram-editor php bin/console.php source:monitor --fl
docker exec mcp-telegram-editor php bin/console.php source:monitor --hh
docker exec mcp-telegram-editor php bin/console.php source:report --daily
```
* **Команды мониторинга и отчётности**: `Cli\Commands\SourceMonitorCommand` выполняет PHP pre-check через синк-диспатчер источника (`OpenRouterDispatcher`, `FLDispatcher`, `HHDispatcher` с контрактом `Magistrale\Contracts\PendingInterface` + `App\Traits\PendingTrait`, связка `[Client, Model]` настраивается в `definitions/sources.php` и инжектится через `SourceInflector::setup()`): запускает `dispatch()` и проверяет `count()`, полностью пропуская запуск `AgyAgent` при сбое синка или `0` `pending`-записей. `Cli\Commands\SourceReportCommand` (`App\Dispatchers\Source\ReportDispatcher` + `storage/app/templates/report.plate.php`) читает карту моделей напрямую из `definitions/sources.php` и взаимодействует с Telegram через `TelegramObserver` (`ObservableInterface`). Привязка драйвера и LLM-модели задаётся кортежем `'agent' => [AgyAgent::class, $model]` в `definitions/commands.php` (`openrouter` → `gemini-4-neon-xhigh`, `fl` → `gemini-4-hydrogen-high`, `hh` → `gemini-4-hydrogen-medium`).
* **Защита от гонок (Redis Lock / PSR-16 Cache)**: Перед выполнением любой опции в `AbstractCommand::execute()` захватывается атомарный распределённый лок из `definitions/commands.php` через `CacheInterface` (`extends Psr\SimpleCache\CacheInterface`, атрибут `#[NoDiscard]` на `locked()`, регистрируется в `Magistrale\Providers\RedisProvider` с колбэком `redis.encode` в `setCallback()`, нативным `array_all()` в `setMultiple()`, `SET key 1 NX EX ttl` по прямому TCP RESP-протоколу с поддержкой рекурсивного чтения массивов `*` и единым `'ttl'` из `definitions/redis.php`) и гарантированно освобождается через `delete()` в блоке `finally`.
* **Драйверы AI-агентов (`Magistrale\Agents` + `AgentProvider`)**: Реализуют `AgentInterface`, регистрируются в DI-контейнере через `Magistrale\Providers\AgentProvider` и настраиваются по FQCN в `definitions/agents.php`:
  * `AgyAgent` — создаёт изолированный эфемерный каталог `HOME` в `/tmp/agy-home-{source}`, прокидывает симлинки конфигурации и запускает процесс `agy` с моделью источника (`--print-timeout 1200s`, без 60-секундного дефолта Symfony Process), удаляя временный `HOME` по завершении.
  * `HermesAgent` — заготовка драйвера под протокол ACP (Agent Communication Protocol).

### 3. Менеджер очереди и планировщик расписаний (`queue:manager`)
```bash
docker exec mcp-telegram-editor php bin/console.php queue:manager --work
docker exec mcp-telegram-editor php bin/console.php queue:manager --status
docker exec mcp-telegram-editor php bin/console.php queue:manager --switch
docker exec mcp-telegram-editor php bin/console.php queue:manager --remove="source:monitor --fl"
docker exec mcp-telegram-editor php bin/console.php queue:manager --clear
```
* **Команда и конфигурация**: `Cli\Commands\QueueManagerCommand` и плоский конфиг `definitions/queue.php` (`timezone` из `QUEUE_TIMEZONE`, `keys`, `templates` с именованными шаблонами расписаний вроде `weekdays`, и `schedules` с полными CLI-строками задач и поддержкой одиночных cron-выражений, композитных массивов масок и шаблонов через `dragonmantank/cron-expression` — форк `EgorBaklach/cron-expression:v3.6.2` под PHP 8.6; TTL берётся централизованно из `$cache->config['ttl']` / `definitions/redis.php`).
* **Миксин, оператор и диспетчеры (`src/Magistrale/Dispatchers/Queue/`)**: `QueueMixin` отвечает исключительно за Redis-очередь (`pending()`, `push()` с O(1) дедупликацией через `array_flip()` и `pause()`); `ScheduleOperator` (`definitions/operators.php`, подключаемый к `Queue\AbstractDispatcher` через `OperableInterface` + `CallbackInflector`) инкапсулирует всю логику расписаний — `schedule.resolve` (раскрытие строк, массивов и шаблонов с дедупликацией через pipe `|>`) и конвейер `schedule.due` (`CronExpression::isDue()` с `array_any()` и `QUEUE_TIMEZONE`); предметные диспетчеры (`WorkDispatcher`, `StatusDispatcher`, `SwitchDispatcher`, `RemoveDispatcher`, `ClearDispatcher`) управляют FIFO-очередью Redis, продлением лока воркера и последовательным запуском задач через `StringInput` без наложения процессов `agy` в памяти.

---

## 🧪 Тестирование и Среда разработки (LSP/IDE)

* Запуск всех тестов (`35 tests, 334 assertions`):
  ```bash
  docker exec mcp-telegram-editor vendor/bin/phpunit --testdox
  ```
* Покрытие включает: `ApplicationTest` (DI-контейнер, `TemplateProvider` и система миксинов), `HttpTest` (CORS, preflight `OPTIONS` `204`, закрытие MCP-сессий `DELETE /` без дублирования маршрутов и стратегии ответов), `DatabaseMigrationTest` (Eloquent, все сценарии `db:migrate` включая защиту от невалидных целей, а также обратимость и порядок колонок миграции `source_status`), `TelegramTest` (все 7 инструментов включая `notify`, `TelegramObserver`, откат транзакций при сетевых сбоях и экранирование спецсимволов `ILIKE`), `OpenRouterTest` (`OpenRouterDispatcher`, `GetPendingModelsTool` с `sync=false/true` и `limit`, `MarkModelTool`, `ingest` через `ON CONFLICT DO NOTHING RETURNING`, NAT64 failover и живые уведомления `TelegramObserver`), `FLTest` (`FLDispatcher`, `FLOperator`, `FLMixin` на `Dom\HTMLDocument`/`SimpleXMLElement`, `GetPendingOrdersTool`, `NotifyOrderTool`, `MarkOrderTool`, дедупликация по `hash`, фильтрация мелких задач в `skipped`, RSS-фоллбек и живые уведомления `TelegramObserver` о перехваченных HTTP-сбоях), `HHTest` (`HHDispatcher`, `HHOperator`, `HHMixin` на `Dom\HTMLDocument`/`SimpleXMLElement`, `GetPendingVacanciesTool`, `NotifyVacancyTool`, `MarkVacancyTool`, парсинг `HH-Lux-InitialState`, склейка мультирегиональных клонов в `address`, `hh_schedule[]` и RSS-фоллбек), `SourceMonitorTest` (PSR-16 `CacheInterface`, `RedisProvider`, Redis-локи, pre-check через диспатчеры с пропуском агента при `0` pending или ошибке синка, жизненный цикл эфемерного `HOME`, проброс моделей из `AgentProvider`, уведомления об ошибках агента, коды возврата CLI для `--openrouter`, `--fl` и `--hh`, а также сводный 24-часовой отчёт `source:report --daily` через `ReportDispatcher`) и `QueueTest` (`ScheduleOperator` для одиночных/композитных cron-масок, шаблонов и таймзон на базе `dragonmantank/cron-expression` через конвейер `schedule.resolve` / `schedule.due`, `QueueMixin` с дедупликацией `push`, чтение RESP-массивов, управление через `--status`/`--switch`/`--remove`/`--clear` и строго последовательное FIFO-выполнение в `WorkDispatcher` со стабами синк-диспатчеров).
* Для помощи LSP/IDE (Intelephense) используется файл `_ide_helper.php`:
  * **Обязательное пополнение для миксинов**: При создании новых миксинов (`src/Magistrale/Mixins/*Mixin.php` и `src/App/Mixins/*Mixin.php`) агент обязан автоматически дополнять `_ide_helper.php` соответствующими `@method`-аннотациями на целевом классе, чтобы избежать предупреждений LSP (`Undefined method`).
  * В остальных случаях (вне системы миксинов) дополнять `_ide_helper.php` заглушками можно только по прямому запросу пользователя.

---

## 🎯 Текущий статус разработки (Session State)

* **Стек и рантайм (PHP 8.6.0)**: Контейнер и зависимости переведены на `php:8.6-cli-alpine`, Composer `2.11`, Symfony `8.2`, `mcp/sdk 0.10`, PHPUnit `13.4`, Eloquent `13.44`, Guzzle `8.6`, Laminas (`1.21`/`2.15`/`3.22`) и форк `EgorBaklach/cron-expression:v3.6.2`. В кодовой базе задействованы нативные возможности PHP 8.4–8.6 (`Dom\HTMLDocument`, `array_any`, `array_all`, `array_find`, `array_first`, `array_last`, pipe `|>`, PFA `?`, `mb_trim`, `new Class()->`, `public protected(set)`, `#[NoDiscard]`, `WeakMap`), а также HTTP-маршрут `DELETE /` для корректного закрытия MCP-сессий.
* **Архитектура слоёв (`Framework` / `Magistrale` / `App`)**: Завершено строгое разделение инфраструктурного ядра `Magistrale` (0 зависимостей от `App`) и прикладного слоя `App`, стандартизировано именование `[Назначение][Слой]`, унифицированы инфлекторы (`AbstractInflector` с `array_reduce` по цепочке `[$object::class, ...class_parents($object), ...class_implements($object)]`, `SourceInflector` с `setup(Client, Model)` из `definitions/sources.php`), миксины (`MixinInterface` + `MacroableInterface`, базовый `AbstractMixin` с `dom()` и `xml()`), трейты источников (`App\Traits\PendingTrait` под `Magistrale\Contracts\PendingInterface` и `App\Traits\SourceTrait` на нативных `$primaryKey`/`$hidden` Eloquent), колбэки, операторы и хелперы (`OperableInterface` + `CallbackInterface` + `OperatorInterface` + `ArrayHelper` через `CallbackInflector`), шаблонизатор `league/plates` (`TemplateProvider` + `definitions/template.php` с автоэкранированием строковых данных через `$template->e()` и шаблонами `storage/app/templates/*.plate.php`), наблюдатели (`ObserverInterface` с вариативным `update(mixed ...$payload)` + `ObservableInterface` + `ObserverInflector` + `AbstractObserver` / `TelegramObserver`), ленивая регистрация CLI-команд (`SymfonyConsole::inset()` через `addCommand()` + `AbstractCommand` с единой системой Redis-локов) и пакетная вставка БД (`QueryMixin::ingest()` / `EloquentMixin::ingest()` через `INSERT ... ON CONFLICT DO NOTHING RETURNING`).
* **Telegram Bot API 10.3 & Personal Notifications**: Поддержана отправка и редактирование постов через `sendRichMessage` и `editMessageText` (`rich_message`), а также личные уведомления админу (`TELEGRAM_ADMIN_ID`) об ошибках пайплайнов и аналитических инсайтах через `TelegramObserver` и MCP-инструмент `notify` (`NotifyTool`).
* **Source Status & PHP Pre-Check**: Во всех трёх таблицах источников (`openrouter_models`, `fl_orders`, `hh_vacancies`) поле `published` заменено на PostgreSQL ENUM `source_status` (`App\Enums\SourceStatus`: `pending`, `published`, `skipped`, размещено перед `created_at`/`updated_at`). `SourceMonitorCommand` выполняет синхронизацию и проверку `count()` в PHP и не запускает `AgyAgent`, если `pending`-записей нет; батч-лимит (`limit = 10`) задаётся в `definitions/clients.php → criteria`.
* **OpenRouter Tracker & Source Monitor**: Реализован полный цикл мониторинга бесплатных моделей OpenRouter (`OpenRouterModel` с `primaryKey = model_id`, `get_pending_models(sync?)`, `mark_model(modelId, status?)`), NAT64 IPv6 failover и оркестрация фонового запуска AI-агентов через `source:monitor --openrouter` с Redis-блокировками и `AgentProvider`.
* **FL.ru Tracker & Source Monitor**: Полностью реализован пайплайн мониторинга заказов FL.ru (`fl_orders` с `PRIMARY KEY (project_id)`, `FLClient`, `FLOperator`, `FLMixin`, `Source\FLDispatcher`, инструменты `get_pending_orders(sync?)`, `notify_order` и `mark_order(projectId, status?)`, CLI-вызов `source:monitor --fl`).
* **HH.ru Tracker & Source Monitor**: Полностью реализован пайплайн мониторинга вакансий HH.ru (`hh_vacancies` с `PRIMARY KEY (vacancy_id)` и `hh_schedule[]`, `HHClient`, `HHOperator`, `HHMixin`, `Source\HHDispatcher`, инструменты `get_pending_vacancies(sync?)`, `notify_vacancy` и `mark_vacancy(vacancyId, status?)`, CLI-вызов `source:monitor --hh`).
* **Redis Queue Manager & Cron Scheduler (`queue:manager`)**: Реализована единая FIFO-очередь фоновых задач в Redis со встроенным планировщиком крон-расписаний (`dragonmantank/cron-expression`, композитные массивы масок, часовой пояс `QUEUE_TIMEZONE` и оператор шаблонов `ScheduleOperator`), защитой от дублей в очереди, автоматическим продлением TTL лока воркера и командами управления (`--work`, `--status`, `--switch`, `--remove`, `--clear`).

---

## 📡 Скиллы агента (`.agents/skills/`)

* **`developer-profile`** — профессиональный профиль, стек технологий, портфолио проектов и коммерческие условия разработчика (приватные контакты вынесены в локальный `.agents/skills/developer-profile/.env`).
* **`source-monitor`** — универсальный pipeline обработки `pending`-записей внешних источников из БД (5 шагов: получение партии через `get_pending_*` с `sync: false` для CLI и `sync: true` для интерактивных запросов → анализ и фильтрация → подготовка материала → доставка → фиксация статуса `published` / `skipped`). Подключённые источники: `openrouter` (бесплатные AI-модели), `fl` (дайджест заказов FL.ru с автогенерацией отклика) и `hh` (дайджест вакансий HH.ru с автогенерацией сопроводительного письма).
* **`telegram_editor_strategy`** — правила составления лонгридов для канала Strong Elephant (тональность, Rich HTML формат с таблицами, списками, заголовками и аккордеонами, объём 4000-8000 символов, методология Фундамент → Каркас → Структура → Финал).
