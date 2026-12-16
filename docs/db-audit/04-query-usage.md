# 04. Фактическое использование данных (по коду)

Источники: `app/Repositories/**`, `core/App/**`, `app/Http/Controllers/**`, `app/Console/Commands/**`, `app/Services/**` (статический поиск по именам таблиц/моделей/DB::). Полный перечень совпадений: см. `git grep` по имени таблицы/модели; ниже — существенные подтверждённые точки. Частота выполнения без runtime-статистики **не утверждается**.

## Легенда
- R = SELECT/чтение, W = INSERT/UPDATE/DELETE/UPSERT, RAW = raw SQL/DB::table/statement.
- Транзакции/блокировки отмечены отдельно.

## account_to_user (pivot)
- R/W: `app/Repositories/Account/AccountEloquentRepository.php:74-86` — `users()->sync($ids)` (W), `DB::table(account_to_user)->where(user)->groupBy(account)->pluck(account)` (R/RAW обход ORM для reverse lookup).
- R: `app/Repositories/User/UserEloquentRepository.php:99` — `accounts()->sync(...)` (W через relation).
- R: связи Eloquent `Account::users()` (`app/Models/Account/Account.php:78-86`), `User::accounts()` (`app/Models/User.php:132-140`).
- Колонки: `account,user,fraction,ownerDate`.

## accounts
- R: `app/Repositories/Billing/InvoiceEloquentRepository.php:57-105` — JOIN `accounts` к `invoices` по `account_id=id`, фильтр `accounts.id!=SNT`, `accounts.is_invoicing=true`, сортировка `accounts.sort_value`, `select/pluck accounts.id`.
- R: `app/Repositories/Billing/PaymentEloquentRepository.php:75-77` — LEFT JOIN `accounts` к `payments` по `account_id=id` для выборки/фильтров.
- R/W: `app/Repositories/Account/AccountEloquentRepository.php` — CRUD через Eloquent/репозиторий, sync users.
- R/W: `core/App/Account/*` (Create/Save/List/Report commands), `app/Http/Controllers/Admin/Account/*`, `Profile/AccountController.php`.
- W: `core/App/Billing/*` (обновление баланса/связанные операции) — через AccountService/Repository (подтверждать по конкретной команде).
- RAW: `app/Console/Commands/Billing/MigrateAllocations.php:138+` — `DB::select` по accounts (миграционная команда).
- Блокировки: `app/Services/Db/AccountLock.php` использует `locks` для блокировки аккаунта (см. locks).

## acquiring
- W: `app/Repositories/Billing/AcquiringEloquentRepository.php` — save.
- R/W: `core/App/Billing/Acquiring/CreatePaymentLinkCommand.php:47-57` (save), `HandleSubmitWebhookCommand.php:87` (save), `HandleFailedWebhookCommand.php:27` (save), `app/Http/Controllers/Api/Billing/WebhookController.php`, `Profile/PaymentController.php`.
- Индексы по коду/БД: `account_id`, `user_id`, `invoice_id`, `payment_id`, `status`, `created_at`.

## billing_allocations
- R: `app/Repositories/Billing/AllocationEloquentRepository.php:96-170` — выборки по `payment_id`, `claim_id`, `account_id`, суммы `SUM(amount) GROUP BY payment_id` (`:132-134`), `pluck(total,payment_id)`, сортировка по `id`.
- W: `AllocationEloquentRepository.php` save/delete (через model); `core/App/Billing/Allocation/AllocateCommand.php`, `AllocateAllCommand.php`, `ReverseAllocationCommand.php`.
- RAW: `app/Console/Commands/Billing/MigrateAllocations.php:42-170` — `DB::selectOne/DB::select` по claims/payments/billing_allocations (миграция данных).
- Транзакции/блокировки: allocation-команды используют `DbServiceInterface`/`AccountLockInterface` (см. `core/App/Billing/Allocation/*`, `app/Services/Db/*`).

## claim_to_objects
- R: `app/Repositories/Billing/ClaimToObjectEloquentRepository.php:74` — `where(claim_id, $claimId)`.
- W: репозиторий save/create; используется в `core/App/Billing/Claim/*` (связка claim с объектами начисления/счётчиком).
- ФК: `claim_id -> claims.id` (CASCADE).

## claims
- R: `app/Repositories/Billing/ClaimEloquentRepository.php:75-90` — `select claims.*`, фильтр `is_locked=false`, `whereHas(invoice.period_id)`, `where(invoice_id)`.
- W: `ClaimEloquentRepository.php:81-84` — массовая блокировка `update([is_locked=>true])` по периоду через relation invoice.
- R/W: `core/App/Billing/Claim/*` (Save/Create/CheckClaimForCounterChangeCommand/Delete/Update), `core/App/Billing/Allocation/*`, `core/App/Billing/Invoice/*`.
- RAW/Console: `app/Console/Commands/Billing/PeriodDataTruncate.php` (pluck ids, forceDelete), `MigrateAllocations.php:158+` (DB::select claims).
- Важные колонки в запросах: `invoice_id`, `service_id`, `original_service_id`, `original_claim_id`, `is_locked`, `is_paid`, `tariff`, `quantity`, `cost`.

## counter_history
- R/W: `app/Repositories/CounterHistory/CounterHistoryEloquentRepository.php` (CRUD/search), `core/App/CounterHistory/*`, `core/App/Billing/Claim/CheckClaimForCounterChangeCommand.php`.
- Связи в использовании: `counter_id`, `previous_id`, `claim_id`, `file_id`, `user_id`.
- Console: `app/Console/Commands/Counters/GenerateCounterReadings.php` (чтение/генерация).

## counters
- R/W: `app/Repositories/Counter/CounterEloquentRepository.php`, `core/App/Counter/*`, Admin/Profile controllers.
- Console: `app/Console/Commands/Counters/GenerateCounterReadings.php:47-49` — выборка счётчиков, прогресс по count.
- Важные фильтры: `account_id`, `is_invoicing`, `type`.

## ex_data
- R/W: `app/Repositories/Infra/ExDataRepository.php`, `app/Repositories/Infra/ExDataEloquentMapper.php`; используется Account/User для доп. данных (`type+reference_id`).
- Полиморфная выборка: `where(type=...).where(reference_id=...)`.

## file_folders
- R/W: `app/Repositories/Folders/FolderEloquentRepository.php`, `core/App/Folders/*`, Admin/Public file controllers.

## files
- R: `app/Repositories/Files/FileEloquentRepository.php:74` — `select id whereRaw(...)` (поиск).
- R/W: `core/App/Files/*`, `core/App/News/*`, `core/App/HelpDesk/*`, `counter_history` file relation.
- Console: `app/Console/Commands/Billing/PeriodDataTruncate.php:215,229` (count/forceDelete files по payment-related ids), `app/Console/Commands/Storage/ClearFilesCommand.php` (удаление неиспользуемых файлов — команда существует; факт наличия).
- Поля выборок: `id`, `related_id`, `type`, `order`, `folder_id`, `name/path/ext`.

## history_changes
- R/W: `app/Repositories/HistoryChanges/HistoryChangesEloquentRepository.php`, `core/App/HistoryChanges/*`.
- Console RAW/QueryBuilder: `app/Console/Commands/DB/ClearHistoryChangesTable.php:119-230` — выбор orphan ids (`type`/`reference_type`, `whereNotExists` по таблице сущности, `DB::raw`), удаление батчами `whereIn(...)->forceDelete()`.
- Console: `PeriodDataTruncate.php:253-271` — удаление history_changes по `type/reference_type` INVOICE/CLAIM/PAYMENT и `reference_id`.
- Console: `ClearOldDataCommand.php:36-40` — выбор/удаление по `created_at < cutoff`.

## invoices
- R: `app/Repositories/Billing/InvoiceEloquentRepository.php:57-114` — JOIN accounts, фильтры `period_id`, `type=REGULAR`, `is_locked=false`, `account.is_invoicing`.
- W: `InvoiceEloquentRepository.php:112-115` — массовая блокировка `update([is_locked=>true])` по `period_id`.
- R/W: `core/App/Billing/Invoice/*`, `core/App/Billing/Payment/*`, `core/App/Billing/Claim/*`, `core/App/Billing/Allocation/*`, Admin/Profile controllers.
- Console: `PeriodDataTruncate.php` (выбор/удаление), `CreateMembershipInvoices.php`, `CreateTargetInvoices.php`.

## jobs / failed_jobs / migrations / password_* / personal_access_tokens
- Прямых прикладных обращений по имени модели не обнаружено в `app/core` скане (кроме инфраструктуры Laravel). Использование — стандартное Laravel/Sanctum/queue (inferred).

## locks
- R/W/RAW: `app/Console/Commands/DB/ClearLocksTable.php:40-116` — фильтры по `name`, `expire_at`, `count/select groupBy name`, `delete`.
- R/W: `app/Services/Db/AccountLock.php` (блокировка аккаунта/ресурса, использует таблицу `locks`/DB service) — инфраструктурный слой.
- Колонки: `name`, `expire_at`.

## news
- R: `app/Repositories/News/NewsEloquentRepository.php:78-87` — `select id whereRaw(...) get()`.
- W: `NewsEloquentRepository.php:47+ save`, `core/App/News/SaveCommand.php:45`.

## options
- R/W: `app/Repositories/Option/OptionEloquentRepository.php`, `core/App/Options/*`; миграции меняли формат `data->value` JSON.

## payment_odata_documents
- R: `app/Repositories/Billing/OdataDocumentEloquentRepository.php:26` — `whereHas('payment', paid_at >= from)`.
- R/W: `core/App/Billing/Payment/OData/*`, console export команды.

## payment_transactions
- R: `app/Repositories/Billing/TransactionEloquentRepository.php:81-84` — `where(is_locked=false)`, `whereHas(claim.invoice.period_id)`.
- W: `TransactionEloquentRepository.php:70-85` — delete by `claim_id`/`payment_id`, массовый lock update по периоду.
- Console: `MigratePaymentTransactions.php:20-45` — читает verified payments ordered by id, проверяет существование по `payment_id`, создаёт Transaction.

## payments
- R: `app/Repositories/Billing/PaymentEloquentRepository.php:75-77` — select payments + LEFT JOIN accounts.
- R: `app/Repositories/Billing/OdataDocumentEloquentRepository.php:26` — фильтр по `payments.paid_at` через relation.
- R/W: `core/App/Billing/Payment/*`, `core/App/Billing/Allocation/*`, `core/App/Billing/Acquiring/*`, `app/Http/Controllers/Admin/Billing/Payment*`, `Profile/Payment*`, `Treasury/*`.
- Console: `MigratePaymentTransactions.php`, `PeriodDataTruncate.php:235` (forceDelete by ids).

## periods
- R/W: `app/Repositories/Billing/PeriodEloquentRepository.php`, `core/App/Billing/Period/*`.
- R: `app/Http/Controllers/Profile/HomeController.php:83` — получение периода по id/первый.
- Console: `ResetPeriodPayments.php:32` (find), `PeriodDataTruncate.php:49` (find).

## roles / roles_to_permissions / roles_to_users
- R/W: `app/Repositories/Access/RoleEloquentRepository.php:57-93` — прямой DB::table delete/insert для permissions, select/groupBy/pluck для role_id по user.
- R/W: `app/Repositories/User/UserEloquentRepository.php:85` — `roles()->sync(...)`.
- R: `RoleEloquentMapper.php` / relations.

## sent_emails
- Модель есть (`app/Models/Infra/SentEmail.php`), прямых массовых запросов в скане по имени модели немного; используется в mail/infra flow (inferred, требует точечной трассировки `SentEmail::`/`sent_emails`).

## services
- R/W: `app/Repositories/Billing/ServiceEloquentRepository.php`, `core/App/Billing/Service/*`.
- R: `core/App/Billing/Claim/GetFormDataCommand.php:44` (первый service), `SaveValidator.php:36` (`Service::query()->whereKey(...)->exists()`).

## ticket_*
- R/W: `app/Repositories/HelpDesk/*`, `core/App/HelpDesk/*`, `app/Http/Controllers/Profile/HelpDesk/*`, Admin HelpDesk.
- Полиморфные файлы тикета через `files.related_id/type`.

## tokens / uids
- R/W: `app/Repositories/Infra/Token/TokenEloquentRepository.php:30-41` (`find`, `where(id)->delete`).
- R/W: `app/Repositories/Infra/Uid/UidEloquentRepository.php:21-65` (`find`, `where(type,reference_id)`).

## user_info
- R/W: `app/Repositories/User/UserEloquentRepository.php:101-140` — `where(user_id)->first()`, LEFT JOIN `user_info` к `users`.

## users
- R/W: `app/Repositories/User/UserEloquentRepository.php` (select/join/sync roles/accounts), `app/Repositories/Access/RoleEloquentRepository.php` (role lookup).
- W (обход репозитория, прямой Eloquent): `app/Http/Controllers/Auth/LoginController.php:30,46`, `Auth/SetPasswordController.php:73` — `forceFill([logged_in_at=>now()])->save()`.
- R: `AccountEloquentRepository.php` использует `AccountToUser::USER` для поиска аккаунтов пользователя.

## Cross-cutting наблюдения по доступу
- Транзакции: используются через `Core\Contracts\DbServiceInterface` / `App\Services\Db\DbService` (см. binding). Явные `DB::transaction` в коде встречаются точечно (требует отдельного grep по месту использования DbService).
- Блокировки: `locks` + `AccountLock` (`app/Services/Db/AccountLock.php`), консольная очистка `ClearLocksTable`.
- Массовые операции: `PeriodDataTruncate`, `ClearHistoryChangesTable`, `MigrateAllocations`, `MigratePaymentTransactions`.
- Raw SQL: миграционные/maintenance команды (`MigrateAllocations`, `ResetAutoIncrement`, `PeriodDataTruncate`, `ClearHistoryChangesTable`).
- Кэш: явных cache tags/key по таблицам в репозиториях не выявлено быстрым сканом; локальный in-memory cache присутствует (`app/Repositories/Shared/Cache/*`) — влияние на конкретные таблицы требует трассировки.
