# 08. Контроль полноты

## Проверенные источники

### Код/конфиг
- `config/database.php` — подключения БД.
- `docker-compose.yml` — фактический DB-сервис/версия образа.
- `database/migrations/` — 91 миграция (все просмотрены выборочно + полный список/маппинг по именам и `Schema::`).
- `app/Models/` — 35 файлов моделей/базовых классов.
- `app/Repositories/` — репозитории/мапперы/traits/relations assemblers.
- `core/Domains/` — домены, entities, repository interfaces, enums (по структуре и ключевым файлам).
- `core/App/` — application commands/handlers/use-cases (по структуре + точечные billing/auth/counter команды).
- `app/Providers/BindingProvider.php` — DI bindings.
- `app/Http/Controllers/` — точки входа (выборочно + grep по запросам/таблицам).
- `app/Console/Commands/` — консольные операции с БД (включая raw SQL/maintenance).
- `app/Services/` — сервисы (Db/AccountLock, Mail, Logs и др., выборочно).
- `docs/` — существующая документация по billing/архитектуре/frontend.

### БД (live, read-only)
- `information_schema.TABLES` — список таблиц, размеры, engine/collation.
- `information_schema.COLUMNS` — полные колонки/типы/null/default/extra.
- `information_schema.STATISTICS` — индексы.
- `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` — FK и правила.
- `information_schema.VIEWS/TRIGGERS/ROUTINES/EVENTS` — отсутствие объектов.
- `SELECT VERSION()` — версия MySQL.

## Статистика покрытия

| Метрика | Значение |
|---|---:|
| Таблицы в БД (base) | 39 |
| Таблицы описаны в 01-schema.yaml | 39/39 |
| Модели (файлы в app/Models) | 35 |
| Модели с TABLE (маппинг на таблицу) | 33 |
| Таблицы без модели Eloquent | 6 (`failed_jobs`,`jobs`,`migrations`,`password_reset_tokens`,`password_resets`,`personal_access_tokens`) |
| Миграции | 91 |
| Домены core/Domains | 16 |
| Репозитории Eloquent | 23 |
| Мапперы Eloquent | 23 |
| Repository interfaces | 27 |
| Физические FK | 44 |
| Логические связи зафиксированы | 20 (см. `02-relations.md`) |
| JOIN в коде (статический поиск) | 3 прямых join/leftJoin места |
| Raw DB usage места (статический поиск) | 16 (`DB::table/select/statement/insert/update/delete/raw`) |
| Views/Triggers/Routines/Events | 0/0/0/0 |

## Что подтверждено фактически
- Структура БД — по live `information_schema` (MySQL 8.0.32, schema `Laravel`).
- FK/индексы/колонки/типы — по live metadata.
- Маппинг модель↔таблица↔репозиторий↔домен — по коду.
- Наличие raw SQL/обходов репозитория — по статическому поиску.

## Ограничения / что не удалось подтвердить
- Не выполнялся `php artisan`/runtime introspection через приложение (только MySQL metadata); контейнеры Sail кроме mysql не поднимались.
- Не сравнивалась построчно история `migrations` table vs файлы (только факт наличия таблицы migrations: 89 строк по metadata).
- Не выполнялся полный data-audit значений (запрещено/не требуется) — только агрегированные метаданные таблиц (`TABLE_ROWS`, размеры).
- Не подтверждалась фактическая частота запросов/нагрузка (нет slow log/metrics/APM в рамках аудита).
- Не проверялась production-БД; только локальная dev БД из docker-compose.
- Для некоторых инфраструктурных таблиц (`sent_emails`, sanctum/password/jobs) использование подтверждено частично (по наличию модели/миграции/назначению Laravel) без полного runtime trace.
- `01-schema.yaml` сгенерирован скриптом из `information_schema`; назначение/домен/миграции добавлены автоматически по маппингу (возможны неточности в разделе migrations для data-only миграций, где таблица упомянута текстом).

## Вопросы без ответа / требуют ручной проверки
1. Источник истины для `accounts.balance` vs `invoices/payments/allocations` (расчётный/денормализованный/ручной).
2. Точная бизнес-семантика `invoices.is_locked`, `claims.is_locked`, `payment_transactions.is_locked` и момент снятия/установки во всех сценариях.
3. Полная семантика `payments.invoice_id` nullable (платёж без счёта/аванс/неразнесённый) — подтвердить по всем flows.
4. Используются ли `password_resets` (legacy) и `personal_access_tokens` в текущем runtime.
5. Реальная схема применения миграций на всех средах (dev/stage/prod) — вне локальной БД.
6. Наличие/отсутствие логических дублей данных в `claims.is_paid`/`invoices.payed/debt`/`accounts.balance` в реальных данных (требует отдельного data-audit).
7. Полный перечень мест записи аудита `history_changes` (через сервис/observer) — требует трассировки вызовов.

## Git / воспроизводимость
- Commit: `095dac58 Allocation`
- Dirty worktree на старте: да (см. `00-overview.md`).
- Артефакты аудита: только `docs/db-audit/*`.
