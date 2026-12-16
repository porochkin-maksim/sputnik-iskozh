# 05. Бизнес-логика хранения (по коду)

Только подтверждённое кодом/схемой. Не описывает намерения, не подтверждённые реализацией.

## Функциональные области
`Auth/User`, `Account`, `Access/Roles`, `Billing` (Periods/Services/Invoices/Claims/Payments/Transactions/Allocations/Acquiring/OData), `Counters/CounterHistory`, `News/Files/Folders`, `HelpDesk`, `Options/Infra/HistoryChanges/Mail/Locks`.

## Auth / User
- Таблицы: `users`, `user_info`, `password_reset_tokens`, `password_resets` (legacy), `personal_access_tokens`, `tokens`, `uids`.
- Source of truth: пользователь — `users.id`; профиль/настройки уведомлений — `user_info.user_id` (1:1 по коду join/unique); токены восстановления/доступа — соответствующие token-таблицы.
- Жизненный цикл: создание/обновление через `core/App/User/*` + `UserEloquentRepository`; soft-delete пользователей (`users.deleted_at`).
- Особенности: `users.logged_in_at` обновляется напрямую в auth-контроллерах (`app/Http/Controllers/Auth/LoginController.php:30,46`, `SetPasswordController.php:73`) минуя репозиторий.
- Ограничения: email unique (`users.email`), FK `user_info.user_id -> users.id` CASCADE.

## Account / Участки
- Таблицы: `accounts`, `account_to_user`, `ex_data` (type=account).
- Source of truth: участок — `accounts`; связь владельцев/долей — `account_to_user` (composite PK).
- Ключевые поля: `number`, `size`, `balance` (double), `is_invoicing`, `is_verified`, `primary_user_id` (без FK), `sort_value` (varchar, в модели integer cast).
- Жизненный цикл: CRUD в `core/App/Account/*`; soft-delete (`deleted_at`).
- Связи: invoices/payments/counters/tickets/acquiring/billing_allocations ссылаются на `accounts.id`.

## Access / Roles
- Таблицы: `roles`, `roles_to_users`, `roles_to_permissions`.
- Source of truth: роль — `roles`; назначение роли пользователю — `roles_to_users`; права роли — `roles_to_permissions`.
- Особенности: у pivot ролей колонки `role/user` (не `*_id`), timestamps отключены/частично отсутствуют; запись прав/ролей в репозитории через `DB::table()` (`app/Repositories/Access/RoleEloquentRepository.php`).

## Billing (основная область)

### Периоды и услуги
- Таблицы: `periods`, `services`.
- Source of truth: период — `periods`; услуга — `services` (привязка к period через `period_id`, также `period_from/period_to`).
- Жизненный цикл периода: создание/закрытие в `core/App/Billing/Period/*`; поля `is_closed`, `closed_at`, `closed_by` (FK users SET NULL). Soft-delete включён.
- Жизненный цикл услуги: CRUD `core/App/Billing/Service/*`; soft-delete. Денежные/тарифные поля decimal(10,2).

### Счета (Invoices)
- Таблицы: `invoices`.
- Source of truth: счёт — `invoices` (account+period+type+service_id семантика по коду/миграциям).
- Ключевые поля: `account_id`, `period_id`, `service_id` (nullable, FK SET NULL), `type`, `cost`, `payed`, `debt`, `advance_payment`, `is_locked`, `name`, `link`, `rounding`.
- Жизненный цикл: создание/пересчёт в `core/App/Billing/Invoice/*`; массовая блокировка `is_locked=true` по периоду (`InvoiceEloquentRepository.php:112-115`).
- Связи: имеет claims/payments; используется acquiring.
- Денежные поля: decimal(10,2) (`cost/payed/debt/advance_payment/rounding`).

### Начисления (Claims)
- Таблицы: `claims`, `claim_to_objects`.
- Source of truth: строка начисления — `claims`; привязка к объекту начисления (counter/history и др.) — `claim_to_objects`.
- Ключевые поля: `invoice_id`, `service_id`, `name`, `tariff`, `quantity`, `cost`, `is_paid`, `is_locked`, `original_service_id`, `original_claim_id`, `created_by`.
- Жизненный цикл: создание/обновление/удаление через `core/App/Billing/Claim/*`; `CheckClaimForCounterChangeCommand` создаёт/обновляет claim для показаний счётчика.
- Исторические связи: `original_claim_id -> claims.id` (SET NULL), `original_service_id -> services.id` (SET NULL).
- Блокировка: массово по периоду через invoice relation (`ClaimEloquentRepository.php:81-84`).

### Платежи
- Таблицы: `payments`, `payment_transactions`, `billing_allocations`, `payment_odata_documents`, `acquiring`.
- Source of truth: платёж/поступление — `payments`; распределение платежа на claims — `billing_allocations`; транзакционная детализация для 1C/export — `payment_transactions`; документы OData — `payment_odata_documents`.
- Ключевые поля payment: `account_id`, `invoice_id` (nullable), `type`, `source`, `status`, `name`, `cost`, `verified`, `verified_by`, `created_by`, `payed_at`, `payer_info`, `comment`.
- Жизненный цикл: создание/верификация в `core/App/Billing/Payment/*`; webhook acquiring обновляет связанный acquiring/payment flow (`core/App/Billing/Acquiring/*`).
- Allocation: `billing_allocations` связывает `account_id + payment_id(nullable) + claim_id(nullable) + service_id`; хранит `amount`, `is_reversed`, `reversed_*`, `created_by`, `comment`. Суммы по payment агрегируются (`SUM(amount) GROUP BY payment_id`).
- Transactions: `payment_transactions` (model `Transaction`) связаны с `payment_id` (CASCADE) и `claim_id` (SET NULL), содержат `type`, `cost`, `is_locked`.
- OData docs: связь `payment_id` (CASCADE) и `transaction_id` (SET NULL), статус/ошибка/exported_by.
- Денежные поля: decimal(10,2) в payments/transactions/allocations/acquiring; исключение — `accounts.balance` double.

### Acquiring (эквайринг)
- Таблицы: `acquiring`, связка с `payments`, `invoices`, `accounts`, `users`.
- Source of truth: запись эквайринга — `acquiring`; статус/ссылки оплаты/внешние id (`order_id`, `order_name`, `link`, `status`, `external_id`).
- Жизненный цикл: создание ссылки (`CreatePaymentLinkCommand`), обработка webhook submit/failed (`HandleSubmitWebhookCommand`, `HandleFailedWebhookCommand`).
- Ограничения: FK на account/invoice/payment/user = RESTRICT (удаление связанных сущностей ограничено).

### Денежная модель / точность (факты)
- Decimal(10,2): `claims.tariff/cost`, `invoices.cost/payed/debt/advance_payment/rounding`, `payments.cost`, `payment_transactions.cost`, `acquiring.cost`, `billing_allocations.amount`, `services.cost`, `counters.limit/over_limit_cost`.
- Не decimal: `accounts.balance` = double.
- Округление: отдельное поле `invoices.rounding` (добавлено миграцией `2026_06_16_000003_add_rounding_to_invoices_table.php`).

### Блокировки и целостность операций
- Тех. блокировки: `locks` + `app/Services/Db/AccountLock.php` / `DbService`.
- Бизнес-блокировка записей: флаги `is_locked` на `invoices`, `claims`, `payment_transactions` (массовая установка по периоду в репозиториях).
- Транзакции БД: абстрагированы через `DbServiceInterface`/DbService; точные границы — в командах billing (проверять точечно по команде).

## Counters / Показания
- Таблицы: `counters`, `counter_history`.
- Source of truth: счётчик — `counters`; показание — `counter_history`.
- Жизненный цикл: CRUD счётчиков/истории в `core/App/Counter*`; генерация показаний командой `Counters/GenerateCounterReadings`.
- Связи: counter привязан к account; history привязан к counter (+ optional previous_id self, claim_id, file_id, user_id).
- Тип счётчика: enum `water|electricity`.

## News / Files / Folders
- Таблицы: `news`, `files`, `file_folders`.
- Source of truth: новость — `news`; файл — `files`; папка — `file_folders`.
- Полиморфная привязка файлов: `files.related_id + files.type` (news/ticket/counter_history и др. по enum).
- Soft-delete: `news` soft-delete; files/folders — без soft-delete (по схеме/моделям).
- Fulltext: миграции добавляли fulltext для `news`/`files` (`2024_11_02_*`).

## HelpDesk
- Таблицы: `ticket_categories`, `ticket_services`, `tickets`, `ticket_comments` (+ `files` для вложений).
- Source of truth: тикет — `tickets`; комментарий — `ticket_comments`.
- Жизненный цикл: создание/обновление в `core/App/HelpDesk/*`, контроллеры Profile/Admin.
- Ограничения: FK на category/service/user/account с `SET NULL`/`NO ACTION` (по схеме), comments cascade by ticket.

## Options / Infra / Audit
- `options`: key/value (`name` unique, `value` json/text по миграциям).
- `history_changes`: аудит изменений (type create/update/delete, primary/reference polymorphic). Очистка orphan/старых записей консольными командами.
- `sent_emails`: лог отправки писем.
- `locks`: тех. блокировки с `expire_at`.
- `uids`: сопоставление entity_type+entity_id с uid.
- `ex_data`: polymorphic JSON-хранилище доп. данных.
