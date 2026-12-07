# Использование ИИ при разработке — Admin Polls

## Используемые инструменты
- **Antigravity (модель Gemini 4 Neon / планирование и генерация кода)** — проектирование структуры модулей, генерация миграций, сервисов, Form Request-классов, Blade-шаблонов, SVG-схемы и Feature-тестов.
- **Локальное окружение (PHP 8.4, MySQL 8.4, Pest / PHPUnit, `mysqldump`)** — проверка миграций, выполнение автотестов на реальной тестовой базе MySQL `admin_polls_test` и отладка граничных случаев.

## Какие части проекта разрабатывались с помощью ИИ
- Разделение проекта по слоям (`Controllers/Admin|Public|Api`, `Requests`, `Policies`, `Services`, `Observers`, отдельные файлы `routes/`).
- Бизнес-логика (`PollService`, `PollCopyService`, `PollImportService`, `ShortLinkService`, `SubmissionService`, `StatsService`, `CsvExportService`) и консольная команда `polls:fake-responses`.
- Набор Feature- и Unit-тестов, коллекция Bruno, диаграмма `ERD_scheme.svg` и документация.

---

## Реальные ошибки и недочёты ИИ, найденные и исправленные в процессе

### 1. Порядок приоритета middleware для API rate limiting (`throttle:api-stats` срабатывал раньше `api.token`)
- **Как проявилось:** при написании и прогоне теста `StatsApiAndAuditTest` на лимит `60 req/min` для Bearer-токена 56-й запрос в цикле неожиданно вернул `429 Too Many Requests`, хотя перед этим были сделаны запросы без токена и с другим токеном.
- **Причина ошибки:** в `routes/api.php` маршруты были объявлены как `Route::middleware(['api.token', 'throttle:api-stats'])`, однако в Laravel 12 встроенный `ThrottleRequests` находится в глобальном списке `$middlewarePriority`, а пользовательский `AuthenticateApiToken` — нет. Из-за этого ядро переставляло `throttle:api-stats` перед `api.token`, `$request->attributes->get('api_token')` оказывался `null`, и лимитер считал запросы по IP-адресу вместо ID токена.
- **Исправление:** в `bootstrap/app.php` добавлен `$middleware->prependToPriorityList(\Illuminate\Routing\Middleware\ThrottleRequests::class, AuthenticateApiToken::class)`. После этого лимитер гарантированно получает аутентифицированный `ApiToken`, и все 60 запросов проходят с `200`, а 61-й возвращает `429`.

### 2. Регистронезависимая collation в MySQL для 7-символьных кодов `[A-Z]` и несовпадение collation внешнего ключа
- **Как проявилось:** по умолчанию MySQL 8 создаёт строковые поля в `utf8mb4_0900_ai_ci` (case-insensitive), где `ABCDEFG` и `abcdefg` считаются одинаковыми строками при `PRIMARY KEY` / `UNIQUE`, тогда как в задании алфавит короткого кода строго `[A-Z]`. Кроме того, попытка сослаться внешним ключом на `short_link_codes.code` требует полного совпадения charset и collation на обоих концах связи.
- **Исправление:** в миграции `2026_01_01_000004_create_short_links_tables.php` для `short_link_codes.code`, `short_links.code` (и далее `responses.short_link_code`) явно заданы `->charset('ascii')->collation('ascii_bin')`, а для `/{code}` настроен строгий regex-маршрут с исключением `admin|api|up`.

### 3. Ошибки логики в тестах маршрута выхода и порядка проверок публичной отправки
- **Как проявилось:**
  1. В первой версии `AuthAndRolesTest` тест проверял `GET /admin/logout -> assertStatus(404)`, но Laravel при наличии `POST /admin/logout` корректно отдаёт `405 Method Not Allowed`.
  2. В первой версии `ShortLinkAndPublicPollTest` попытка проверить повторную отправку уже использованного `_form_token` делалась на ссылке с `response_limit = 1` после первого прохождения. Поскольку лимит уже был исчерпан, `SubmissionService::resolveForAccess()` (согласно строгому порядку проверок п. 5) возвращал `403 («Лимит прохождений исчерпан»)` ещё до проверки одноразового токена формы (`422`).
- **Исправление:** уточнены оба сценария — проверен код `405` для `GET /admin/logout`, а проверка повторного использования `_form_token` (`422`) вынесена на отдельную ссылку без исчерпанного лимита, сохраняя строгий приоритет `403` при исчерпании лимита.

### 4. Зависимость Unit-теста `TimezoneHelper` от контейнера конфигурации Laravel
- **Как проявилось:** при запуске `php artisan test` модульный тест `TimezoneHelper::formatDisplay()` упал с `BindingResolutionException: Target class [config] does not exist`, так как Pest для `tests/Unit` по умолчанию не загружает приложение Laravel, а `TimezoneHelper::displayTimezone()` читает `config('polls.display_timezone')`.
- **Исправление:** подключён `uses(Tests\TestCase::class)` в `tests/Unit/LargestRemainderAndPluralTest.php`, чтобы проверялась реальная конфигурация `Asia/Aqtau` из `config/polls.php`.
