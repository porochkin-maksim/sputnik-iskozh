# 00. Обзор и инвентаризация

## Контекст снимка
- Дата аудита: 2026-03-17 (локальная сессия).
- Git commit: `095dac58 Allocation` (`git log --oneline -1`).
- Рабочее дерево на момент начала: **грязное** (есть незакоммиченные изменения; аудит ничего не менял в коде/БД, только создавал `docs/db-audit/`).

## СУБД / подключения (без секретов)
- Источник: `config/database.php`, `docker-compose.yml`.
- Default connection: `mysql` (`DB_CONNECTION`, default `mysql`).
- Подключения (конфиг): `sqlite` (file), `mysql` (host/port/db/user/pass из env), `pgsql`, `sqlsrv`.
- Фактически используемая в docker-compose БД: MySQL 8.0 (`mysql/mysql-server:8.0`, service `mysql`, порт `${FORWARD_DB_PORT:-3306}:3306`).
- Фактическая версия (live, `SELECT VERSION()`): `8.0.32`. Источник: контейнер `sputnik-iskozh-mysql-1`.
- Схема/БД (live): `Laravel` (39 base tables). Также присутствуют БД `testing`, `testing_test` (из compose init script) — не анализировались.
- Charset/collation по умолчанию (mysql conn): `utf8mb4` / `utf8mb4_unicode_ci`; `strict=true`.
- Других прикладных БД в коде/конфиге не обнаружено (только стандартные подключения Laravel).

## Метод и ограничения
- Доступ к БД: **есть** (read-only запросы к `information_schema`/метаданным). Данные строк не выгружались, пароли/секреты не выводились.
- Миграции/сидеры/команды изменения данных: **не запускались**.
- Часть выводов по runtime-поведению помечается как `inferred`/`по коду`; фактическая схема — по `information_schema`.
- `database/schema/` отсутствует; SQL-дампов схемы в репозитории не обнаружено (`database/` содержит только `migrations/`, `factories/`, `seeders/`).

## Инвентаризация артефактов
| Артефакт | Кол-во | Источник |
|---|---:|---|
| Миграции | 91 | `database/migrations/*.php` |
| Eloquent-модели (app/Models, включая base/interface) | 35 файлов (33 модели с `TABLE` + `AbstractModel` + `CastsInterface`) | `app/Models/` |
| Таблицы БД (base) | 39 | `information_schema.TABLES` schema `Laravel` |
| Views / Triggers / Routines / Events (БД) | 0 / 0 / 0 / 0 | `information_schema` |
| Доменов (core/Domains) | 16 | `core/Domains/*` |
| Application-слоёв (core/App) | 11 | `core/App/*` |
| Eloquent-репозитории | 23 | `app/Repositories/**/*EloquentRepository.php` |
| Eloquent-мапперы | 23 | `app/Repositories/**/*EloquentMapper.php` |
| Repository interfaces (core) | 27 | `core/Domains/**/*RepositoryInterface.php` |
| Физические FK (БД) | 44 | `information_schema.KEY_COLUMN_USAGE/REFERENTIAL_CONSTRAINTS` |
| Индексы (БД, включая PRIMARY) | 142 строки в STATISTICS | `information_schema.STATISTICS` |

## Домены (core/Domains)
`Access`, `Account`, `Billing` (Acquiring, Allocation, Claim, ClaimToObject, Invoice, Payment, Period, Service, Transaction), `Common`, `Counter`, `CounterHistory`, `Enums`, `Files`, `Folders`, `HelpDesk`, `HistoryChanges`, `Infra` (ExData, Tokens, Uid), `News`, `Option`, `Shared`, `StateSchedule`, `User`.

## Таблицы БД (live, все 39)
`account_to_user`, `accounts`, `acquiring`, `billing_allocations`, `claim_to_objects`, `claims`, `counter_history`, `counters`, `ex_data`, `failed_jobs`, `file_folders`, `files`, `history_changes`, `invoices`, `jobs`, `locks`, `migrations`, `news`, `options`, `password_reset_tokens`, `password_resets`, `payment_odata_documents`, `payment_transactions`, `payments`, `periods`, `personal_access_tokens`, `roles`, `roles_to_permissions`, `roles_to_users`, `sent_emails`, `services`, `ticket_categories`, `ticket_comments`, `ticket_services`, `tickets`, `tokens`, `uids`, `user_info`, `users`.

## Модели ↔ таблицы (Eloquent)
| Модель | Таблица | SoftDeletes | Timestamps |
|---|---|:---:|:---:|
| `Access/Role` | `roles` | нет | нет (`$timestamps=false`) |
| `Access/RoleToPermissions` | `roles_to_permissions` | нет | нет |
| `Access/RoleToUser` | `roles_to_users` | нет | default |
| `Account/Account` | `accounts` | да | default |
| `Account/AccountToUser` | `account_to_user` | нет | default |
| `Billing/Acquiring` | `acquiring` | нет | default |
| `Billing/Allocation` | `billing_allocations` | нет | default |
| `Billing/Claim` | `claims` | нет | default |
| `Billing/ClaimToObject` | `claim_to_objects` | нет | default |
| `Billing/Invoice` | `invoices` | нет | default |
| `Billing/Payment` | `payments` | нет | default |
| `Billing/PaymentOdataDocument` | `payment_odata_documents` | нет | default |
| `Billing/Period` | `periods` | да | default |
| `Billing/Service` | `services` | да | default |
| `Billing/Transaction` | `payment_transactions` | нет | default |
| `Counter/Counter` | `counters` | да | default |
| `Counter/CounterHistory` | `counter_history` | нет | default |
| `File/FolderModel` | `file_folders` | нет | default |
| `Files/FileModel` | `files` | нет | default |
| `HelpDesk/Ticket` | `tickets` | нет | default |
| `HelpDesk/TicketCategory` | `ticket_categories` | нет | default |
| `HelpDesk/TicketComment` | `ticket_comments` | нет | default |
| `HelpDesk/TicketService` | `ticket_services` | нет | default |
| `Infra/ExData` | `ex_data` | нет | default |
| `Infra/HistoryChanges` | `history_changes` | нет | default |
| `Infra/Lock` | `locks` | нет | default |
| `Infra/Option` | `options` | нет | default |
| `Infra/SentEmail` | `sent_emails` | нет | default |
| `Infra/Token` | `tokens` | нет | default |
| `Infra/Uid` | `uids` | нет | нет |
| `Infra/UserInfo` | `user_info` | нет | нет |
| `News` | `news` | да | default |
| `User` | `users` | да | default |

Источник: `app/Models/**` (const `TABLE`, `SoftDeletes`, `$timestamps`).

## Соглашения именования (наблюдаемые)
- Таблицы: в основном `snake_case` множественное (`accounts`, `claims`), pivot/связки — смешанно (`account_to_user`, `roles_to_users`, `roles_to_permissions`, `claim_to_objects`).
- PK: почти везде `id` bigint unsigned AI; исключение — `account_to_user` (составной PK `account+user`, без `id`).
- FK-колонки: `*_id` (и `account`/`user`/`role` в legacy pivot-таблицах ролей/доступа).
- Timestamps: `created_at`/`updated_at` в большинстве таблиц; `deleted_at` для soft-delete (`accounts`, `counters`, `news`, `periods`, `services`, `users`). У `roles`, `roles_to_permissions`, `uids`, `user_info` timestamps отсутствуют/отключены.
- Денежные поля: `decimal(10,2)` (после миграции `2026_05_31_000002_change_decimal_precision_to_2.php`), исключение `accounts.balance` = `double` (legacy).
- JSON: `ex_data.data`, `history_changes.changes`, `options.value` (longtext+json check по данным миграции), `sent_emails.payload`.
- Enum в БД: `counters.type` (`enum('water','electricity')`), `history_changes.type` (`enum('create','update','delete')`).

## Legacy / расхождения (факты, детали в 06-observations)
- Таблицы без Eloquent-модели: `failed_jobs`, `jobs`, `migrations`, `password_reset_tokens`, `password_resets`, `personal_access_tokens` (инфраструктурные Laravel).
- Модель `Billing/Transaction` мапится на таблицу `payment_transactions` (имя модели/файла не совпадает с таблицей; исторически rename transactions→claims).
- Смешение соглашений FK в pivot ролей: колонки `role`/`user` вместо `role_id`/`user_id`.
- `accounts.balance` — `double` (не decimal), при этом деньги в billing в decimal.
- `accounts.sort_value` — varchar, но в модели кастится как `integer`.
- Наличие таблиц/полей, добавленных «латными» миграциями без полного отражения в моделях (см. 03/06).
- Данные миграции содержат деструктивные операции (truncate/drop data) — подтверждено именами/содержанием миграций; в аудите не выполнялись.

## Связанные существующие документы
- `docs/ARCHITECTURE.md`, `docs/FRONTEND_ARCHITECTURE.md`, `docs/architecture-audit.md`
- `docs/billing-invoice-model.md`, `docs/billing-database-analysis.md`
- `docs/payment-transaction-analysis.md`, `docs/billing-allocation-plan.md`, `docs/acquiring-balance-topup-plan.md`, `docs/invoice-rounding-plan.md`
