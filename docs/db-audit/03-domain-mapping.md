# 03. Маппинг DDD ↔ БД

Основано на коде (`core/Domains`, `core/App`, `app/Repositories`, `app/Models`, `app/Providers/BindingProvider.php`). "Читает/изменяет" — по ownership/использованию (inferred где указано), не по runtime-трассировке всех вызовов.

## Цепочки Domain → Entity → Repo Interface → Repo Impl → Mapper → Model → Table

| Domain/контекст | Entity | Repository Interface | Repository Impl | Mapper | Eloquent Model | DB Table | Кто читает (осн.) | Кто изменяет (осн.) |
|---|---|---|---|---|---|---|---|---|
| Account | `core/Domains/Account/AccountEntity.php` | `core/Domains/Account/AccountRepositoryInterface.php` | `app/Repositories/Account/AccountEloquentRepository.php` | `app/Repositories/Account/AccountEloquentMapper.php` | `app/Models/Account/Account.php` | accounts | `core/App/Account/*, app/Http/Controllers/Admin/Account*, Profile/Account*, Billing/*, core/App/Billing/*, app/Services/Db/AccountLock.php` | `core/App/Account/*, core/App/Billing/*, app/Repositories/Account/AccountEloquentRepository.php` |
| `Account/User pivot` | - | - | `- (через AccountEloquentRepository/relations)` | - | `app/Models/Account/AccountToUser.php` | account_to_user | AccountEloquentRepository, UserEloquentRepository (relations) | `AccountEloquentRepository (sync/attach via Eloquent relation)` |
| User | `core/Domains/User/UserEntity.php` | `core/Domains/User/UserRepositoryInterface.php` | `app/Repositories/User/UserEloquentRepository.php` | `app/Repositories/User/UserEloquentMapper.php` | `app/Models/User.php` | users | `core/App/User/*, Controllers Auth/Profile/Admin/User*, Roles` | `core/App/User/*, репозиторий` |
| UserInfo | `core/Domains/User/UserInfoEntity.php (в домене User)` | `UserRepositoryInterface (частично) / прямой доступ` | `app/Repositories/User/UserEloquentRepository.php (join)` | `app/Repositories/User/UserEloquentMapper.php` | `app/Models/Infra/UserInfo.php` | user_info | UserEloquentRepository (LEFT JOIN users.id=user_info.user_id) | UserEloquentRepository |
| `Access/Role` | `core/Domains/Access/RoleEntity.php` | `core/Domains/Access/RoleRepositoryInterface.php` | `app/Repositories/Access/RoleEloquentRepository.php` | `app/Repositories/Access/RoleEloquentMapper.php` | `app/Models/Access/Role.php` | roles | `core/App/Access/*, Admin Controllers` | RoleEloquentRepository |
| `Access/RoleToUser` | - | - | RoleEloquentRepository (DB::table) | - | `app/Models/Access/RoleToUser.php` | roles_to_users | RoleEloquentRepository | `RoleEloquentRepository (DB::table insert/delete)` |
| `Access/RoleToPermissions` | `core/Domains/Access (permission enum/logic)` | - | RoleEloquentRepository (DB::table) | - | `app/Models/Access/RoleToPermissions.php` | roles_to_permissions | RoleEloquentRepository | `RoleEloquentRepository (DB::table insert/delete)` |
| `Billing/Period` | `core/Domains/Billing/Period/PeriodEntity.php` | `core/Domains/Billing/Period/PeriodRepositoryInterface.php` | `app/Repositories/Billing/PeriodEloquentRepository.php` | `app/Repositories/Billing/PeriodEloquentMapper.php` | `app/Models/Billing/Period.php` | periods | `core/App/Billing/Period/*, Invoice/Claim flows, Controllers` | `core/App/Billing/Period/*, репозиторий` |
| `Billing/Service` | `core/Domains/Billing/Service/ServiceEntity.php` | `core/Domains/Billing/Service/ServiceRepositoryInterface.php` | `app/Repositories/Billing/ServiceEloquentRepository.php` | `app/Repositories/Billing/ServiceEloquentMapper.php` | `app/Models/Billing/Service.php` | services | `core/App/Billing/Service/*, Claim/Invoice flows` | `core/App/Billing/Service/*, репозиторий` |
| `Billing/Invoice` | `core/Domains/Billing/Invoice/InvoiceEntity.php` | `core/Domains/Billing/Invoice/InvoiceRepositoryInterface.php` | `app/Repositories/Billing/InvoiceEloquentRepository.php` | `app/Repositories/Billing/InvoiceEloquentMapper.php` | `app/Models/Billing/Invoice.php` | invoices | `core/App/Billing/Invoice/*, Claim/Payment/Allocation, Controllers Admin/Profile` | `core/App/Billing/Invoice/*, репозиторий` |
| `Billing/Claim` | `core/Domains/Billing/Claim/ClaimEntity.php` | `core/Domains/Billing/Claim/ClaimRepositoryInterface.php` | `app/Repositories/Billing/ClaimEloquentRepository.php` | `app/Repositories/Billing/ClaimEloquentMapper.php` | `app/Models/Billing/Claim.php` | claims | `core/App/Billing/Claim/*, Allocation, Invoice, Counter flows` | `core/App/Billing/Claim/*, репозиторий` |
| `Billing/ClaimToObject` | `core/Domains/Billing/ClaimToObject/ClaimToObjectEntity.php` | `core/Domains/Billing/ClaimToObject/ClaimToObjectRepositoryInterface.php` | `app/Repositories/Billing/ClaimToObjectEloquentRepository.php` | `app/Repositories/Billing/ClaimToObjectEloquentMapper.php` | `app/Models/Billing/ClaimToObject.php` | claim_to_objects | `core/App/Billing/Claim* (counter/history links)` | `core/App/Billing/Claim*, репозиторий` |
| `Billing/Payment` | `core/Domains/Billing/Payment/PaymentEntity.php` | `core/Domains/Billing/Payment/PaymentRepositoryInterface.php` | `app/Repositories/Billing/PaymentEloquentRepository.php` | `app/Repositories/Billing/PaymentEloquentMapper.php` | `app/Models/Billing/Payment.php` | payments | `core/App/Billing/Payment/*, Allocation, Acquiring, Controllers Treasury/Profile/Admin` | `core/App/Billing/Payment/*, репозиторий` |
| `Billing/Transaction` | `core/Domains/Billing/Transaction/TransactionEntity.php` | `core/Domains/Billing/Transaction/TransactionRepositoryInterface.php` | `app/Repositories/Billing/TransactionEloquentRepository.php` | `app/Repositories/Billing/TransactionEloquentMapper.php` | `app/Models/Billing/Transaction.php` | payment_transactions | `core/App/Billing/Transaction/*, OData export, Payment flows` | `core/App/Billing/Transaction/*, репозиторий` |
| `Billing/Allocation` | `core/Domains/Billing/Allocation/AllocationEntity.php` | `core/Domains/Billing/Allocation/AllocationRepositoryInterface.php` | `app/Repositories/Billing/AllocationEloquentRepository.php` | `app/Repositories/Billing/AllocationEloquentMapper.php` | `app/Models/Billing/Allocation.php` | billing_allocations | `core/App/Billing/Allocation/*, Payment/Invoice balance logic` | `core/App/Billing/Allocation/*, репозиторий` |
| `Billing/Acquiring` | `core/Domains/Billing/Acquiring/AcquiringEntity.php` | `core/Domains/Billing/Acquiring/Contracts/AcquiringRepositoryInterface.php` | `app/Repositories/Billing/AcquiringEloquentRepository.php` | `app/Repositories/Billing/AcquiringEloquentMapper.php` | `app/Models/Billing/Acquiring.php` | acquiring | `core/App/Billing/Acquiring/*, Webhook/Pay controllers` | `core/App/Billing/Acquiring/*, репозиторий` |
| `Billing/PaymentOdataDocument` | `core/Domains/Billing/Payment/PaymentOdataDocument* (entity)` | `core/Domains/Billing/Payment/PaymentOdataDocumentRepositoryInterface.php` | `app/Repositories/Billing/OdataDocumentEloquentRepository.php` | - (mapper не обнаружен отдельным файлом) | `app/Models/Billing/PaymentOdataDocument.php` | payment_odata_documents | `core/App/Billing/Payment/OData*, Console export` | `core/App/Billing/Payment/OData*, репозиторий` |
| Counter | `core/Domains/Counter/CounterEntity.php` | `core/Domains/Counter/CounterRepositoryInterface.php` | `app/Repositories/Counter/CounterEloquentRepository.php` | `app/Repositories/Counter/CounterEloquentMapper.php` | `app/Models/Counter/Counter.php` | counters | `core/App/Counter/*, Admin/Profile Controllers, Claim counter flow` | `core/App/Counter/*, репозиторий` |
| CounterHistory | `core/Domains/CounterHistory/CounterHistoryEntity.php` | `core/Domains/CounterHistory/CounterHistoryRepositoryInterface.php` | `app/Repositories/CounterHistory/CounterHistoryEloquentRepository.php` | `app/Repositories/CounterHistory/CounterHistoryEloquentMapper.php` | `app/Models/Counter/CounterHistory.php` | counter_history | `core/App/CounterHistory/*, Billing/Claim/CheckClaimForCounterChangeCommand` | `core/App/CounterHistory/*, репозиторий` |
| News | `core/Domains/News/NewsEntity.php` | `core/Domains/News/NewsRepositoryInterface.php` | `app/Repositories/News/NewsEloquentRepository.php` | `app/Repositories/News/NewsEloquentMapper.php` | `app/Models/News.php` | news | `core/App/News/*, Public/Admin Controllers` | `core/App/News/*, репозиторий` |
| Files | `core/Domains/Files/FileEntity.php` | `core/Domains/Files/FileRepositoryInterface.php` | `app/Repositories/Files/FileEloquentRepository.php` | `app/Repositories/Files/FileEloquentMapper.php` | `app/Models/Files/FileModel.php` | files | `core/App/Files/*, News/Ticket/CounterHistory attachments` | `core/App/Files/*, репозиторий` |
| Folders | `core/Domains/Folders/FolderEntity.php` | `core/Domains/Folders/FolderRepositoryInterface.php` | `app/Repositories/Folders/FolderEloquentRepository.php` | `app/Repositories/Folders/FolderEloquentMapper.php` | `app/Models/File/FolderModel.php` | file_folders | `core/App/Folders/*, Admin/Public file controllers` | `core/App/Folders/*, репозиторий` |
| `HelpDesk/Ticket` | `core/Domains/HelpDesk/TicketEntity.php` | `core/Domains/HelpDesk/TicketRepositoryInterface.php` | `app/Repositories/HelpDesk/TicketEloquentRepository.php` | `app/Repositories/HelpDesk/TicketEloquentMapper.php` | `app/Models/HelpDesk/Ticket.php` | tickets | `core/App/HelpDesk/*, Profile/Admin Controllers` | `core/App/HelpDesk/*, репозиторий` |
| `HelpDesk/Category` | `core/Domains/HelpDesk/TicketCategoryEntity.php` | `core/Domains/HelpDesk/TicketCategoryRepositoryInterface.php` | `app/Repositories/HelpDesk/TicketCategoryEloquentRepository.php` | `app/Repositories/HelpDesk/TicketCategoryEloquentMapper.php` | `app/Models/HelpDesk/TicketCategory.php` | ticket_categories | `core/App/HelpDesk/*` | `core/App/HelpDesk/*` |
| `HelpDesk/Service` | `core/Domains/HelpDesk/TicketServiceEntity.php` | `core/Domains/HelpDesk/TicketServiceRepositoryInterface.php` | `app/Repositories/HelpDesk/TicketServiceEloquentRepository.php` | `app/Repositories/HelpDesk/TicketServiceEloquentMapper.php` | `app/Models/HelpDesk/TicketService.php` | ticket_services | `core/App/HelpDesk/*` | `core/App/HelpDesk/*` |
| `HelpDesk/Comment` | `core/Domains/HelpDesk/TicketCommentEntity.php` | `core/Domains/HelpDesk/TicketCommentRepositoryInterface.php` | `app/Repositories/HelpDesk/TicketCommentEloquentRepository.php` | `app/Repositories/HelpDesk/TicketCommentEloquentMapper.php` | `app/Models/HelpDesk/TicketComment.php` | ticket_comments | `core/App/HelpDesk/*` | `core/App/HelpDesk/*` |
| Option | `core/Domains/Option/OptionEntity.php` | `core/Domains/Option/OptionRepositoryInterface.php` | `app/Repositories/Option/OptionEloquentRepository.php` | `app/Repositories/Option/OptionEloquentMapper.php` | `app/Models/Infra/Option.php` | options | `core/App/Options/*, Billing/Acquiring/1C settings usage` | `core/App/Options/*` |
| HistoryChanges | `core/Domains/HistoryChanges/HistoryChangesEntity.php` | `core/Domains/HistoryChanges/HistoryChangesRepositoryInterface.php` | `app/Repositories/HistoryChanges/HistoryChangesEloquentRepository.php` | `app/Repositories/HistoryChanges/HistoryChangesEloquentMapper.php` | `app/Models/Infra/HistoryChanges.php` | history_changes | `core/App/HistoryChanges/*, Admin UI, Console clear` | `core/App/HistoryChanges/*, репозиторий/сервисы записи` |
| `Infra/ExData` | `core/Domains/Infra/ExData/ExDataEntity.php` | `core/Domains/Infra/ExData/Repositories/ExDataRepositoryInterface.php` | `app/Repositories/Infra/ExDataRepository.php` | `app/Repositories/Infra/ExDataEloquentMapper.php` | `app/Models/Infra/ExData.php` | ex_data | `Account/User flows, repos` | ExDataRepository |
| `Infra/Token` | `core/Domains/Infra/Tokens/TokenEntity.php` | `core/Domains/Infra/Tokens/TokenRepositoryInterface.php` | `app/Repositories/Infra/Token/TokenEloquentRepository.php` | - | `app/Models/Infra/Token.php` | tokens | `core/App (auth/token flows)` | TokenEloquentRepository |
| `Infra/Uid` | `core/Domains/Infra/Uid/UidEntity.php` | `core/Domains/Infra/Uid/UidRepositoryInterface.php` | `app/Repositories/Infra/Uid/UidEloquentRepository.php` | - | `app/Models/Infra/Uid.php` | uids | `core/App/Infra/Uid flows` | UidEloquentRepository |
| `Infra/Lock` | - (infra util) | `- (Core\Contracts\AccountLockInterface / Db)` | `- (app/Services/Db/AccountLock.php, app/Services/Db/DbService.php)` | - | `app/Models/Infra/Lock.php` | locks | `AccountLock/DbService, Console ClearLocks` | `AccountLock/DbService` |
| `Infra/SentEmail` | - (infra) | - | `- (прямое/сервисное использование, модель есть)` | - | `app/Models/Infra/SentEmail.php` | sent_emails | `Mail/SentEmail flows (inferred)` | `Mail/SentEmail flows (inferred)` |
| Laravel infra | - | - | - | - | - | jobs | Laravel queue | Laravel queue |
| Laravel infra | - | - | - | - | - | failed_jobs | Laravel queue | Laravel queue |
| Laravel infra | - | - | - | - | - | migrations | Laravel migrator | Laravel migrator |
| Laravel infra | - | - | - | - | - | password_reset_tokens | `Laravel auth/password reset` | `Laravel auth/password reset` |
| Laravel infra | - | - | - | - | - | password_resets | legacy Laravel password reset | не подтверждено активно (legacy) |
| Laravel infra | - | - | - | - | - | personal_access_tokens | Sanctum (потенциально) | Sanctum (потенциально) |

## Таблицы, используемые несколькими доменами (по коду/связям)
- `accounts`: Account, Billing (Invoice/Payment/Acquiring/Allocation/Claim flows), Counter, HelpDesk Ticket, User (pivot), Services/Locks (`AccountLock`).
- `users`: User/Auth, Access (roles), HistoryChanges, Billing (created_by/verified_by/closed_by/exported_by), HelpDesk, SentEmail (логически), Tokens/Locks (косвенно).
- `periods`: Billing/Period, Invoice, Service (period_id/period_from/to), Console billing flows.
- `services`: Billing/Service, Claims, Invoices (service-specific), Allocations, OData mapping.
- `invoices`: Billing/Invoice, Claim, Payment, Acquiring, Allocation (через claims/payments).
- `payments`: Billing/Payment, Allocation, PaymentTransaction, Acquiring, ODataDocument, Profile/Treasury.
- `claims`: Billing/Claim, Allocation, Transaction(payment_transactions.claim_id), ClaimToObject, CounterHistory-driven claims.
- `files`: Files + News + HelpDesk Ticket + CounterHistory (полиморфный related_id/type).
- `history_changes`: HistoryChanges + любой домен, пишущий аудит (через HistoryChangesService/репозиторий; типы полиморфны).
- `ex_data`: Account + User (type-discriminator).

## Сущности/данные, распределённые по нескольким таблицам
- Account: `accounts` + `account_to_user` + `ex_data` (type=account) + связные billing/counter tables.
- User: `users` + `user_info` + `roles_to_users` + `ex_data` (type=user) + `account_to_user`.
- Billing payment: `payments` + `payment_transactions` + `billing_allocations` + `payment_odata_documents` + `acquiring` (связь по payment/invoice).
- Invoice aggregate: `invoices` + `claims` (+ `claim_to_objects`) + `payments` (ссылки) + `billing_allocations` (через claim/payment).
- Counter: `counters` + `counter_history` (+ files через related_id/type).
- HelpDesk ticket: `tickets` + `ticket_comments` + `ticket_services` + `ticket_categories` + files.

## Поля, преобразуемые в Value Objects / Enum (по коду, выборочно)
- `counters.type` ↔ `Core\Domains\Counter\Enums\CounterTypeEnum` (`app/Models/Counter/Counter.php` casts/usage).
- `history_changes.type` ↔ `HistoryTypeEnum` (create/update/delete).
- `payments.type/source/status` ↔ Billing enums (`PaymentTypeEnum`, `PaymentSourceEnum`, etc., см. `app/Models/Billing/Payment.php`, core enums).
- `invoices.type` ↔ `InvoiceTypeEnum`.
- `claims.type` ↔ `ClaimTypeEnum`.
- `acquiring.status` ↔ `AcquiringStatusEnum`.
- `services.type` ↔ `ServiceTypeEnum`.
- `payment_transactions.type` ↔ `PaymentTransactionTypeEnum`.
- `ex_data.type` ↔ `ExDataTypeEnum`.
- `files.type` ↔ `FileTypeEnum`.
- `options.name` ↔ `OptionNameEnum` (логическое сопоставление).
- Денежные/даты/JSON в моделях кастятся через casts/ValueObjects (Money/Date и т.п. в core доменах) — подтверждать по конкретному Entity/Mapper.

## Поля, существующие в БД, но неочевидно представленные в доменной модели (наблюдение)
- `accounts.primary_user_id`, `accounts.is_verified` (есть в модели/миграциях; доменное использование требует точечной проверки).
- `payments.created_by`, `payments.verified_by`, `payments.source`, `payments.payer_info`, `payments.comment` — присутствуют в таблице; использование распределено между Payment/Acquiring/Treasury.
- `claims.created_by`, `claims.name`, `claims.is_paid`, `claims.tariff/quantity` — есть в таблице/модели; семантика частично историческая.
- `invoices.name`, `invoices.link`, `invoices.rounding` — тех/бизнес-поля, не все явно вынесены в rich domain VO.
- `users.logged_in_at`, `user_info.*` (notification flags) — инфраструктурно-пользовательские.
- `sent_emails.payload/to/subject/...` — тех. лог без доменного репозитория.
- `locks` — тех. таблица блокировок, без domain entity.

## Обращения к БД в обход репозиториев (подтверждённые)
- `app/Repositories/Access/RoleEloquentRepository.php:57,68,89` — прямой `DB::table()` для `roles_to_permissions`/`roles_to_users`.
- `app/Repositories/Account/AccountEloquentRepository.php:82` — прямой `DB::table()` для `account_to_user`.
- `app/Console/Commands/Billing/MigrateAllocations.php` — raw `DB::select/selectOne` по billing таблицам.
- `app/Console/Commands/Billing/PeriodDataTruncate.php` — `DB::table(...)->max()/DB::statement(ALTER TABLE AUTO_INCREMENT)`.
- `app/Console/Commands/DB/ClearHistoryChangesTable.php` — Query Builder/DB::raw для history_changes.
- `app/Console/Commands/DB/ClearLocksTable.php` — Query Builder/DB::raw для locks.
- `app/Console/Commands/DB/ResetAutoIncrement.php` — raw SQL `information_schema`/`ALTER TABLE`.
- `app/Services/Db/AccountLock.php` / `app/Services/Db/DbService.php` — инфраструктурный доступ к locks/транзакциям (по назначению).

## Дублирование/расхождение маппинга
- `Billing/Transaction` (domain/entity/repo name) ↔ модель `App\Models\Billing\Transaction` ↔ таблица `payment_transactions` (именная асимметрия).
- `PaymentOdataDocumentRepositoryInterface` привязан к `OdataDocumentEloquentRepository` (имя файла/класса расходится с интерфейсом) — `BindingProvider.php:151`.
- `FolderModel` лежит в `app/Models/File/FolderModel.php`, но домен/репозиторий — `Folders` (`app/Repositories/Folders/*`).
