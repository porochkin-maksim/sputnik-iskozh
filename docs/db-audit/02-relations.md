# 02. Связи между таблицами

Источники: `information_schema` (FK), `app/Models/**` (Eloquent relations), `app/Repositories/**` (JOIN), миграции. Дата снимка: 2026-03-17, commit `095dac58`.

## Физические FK (БД, confirmed)

| source | target | type | enforced_by_db | nullable | on_delete | on_update | evidence | confidence |
|---|---|---|:---:|:---:|---|---|---|---|
| `account_to_user.account` | `accounts.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`account_to_user_account_foreign`) | confirmed |
| `account_to_user.user` | `users.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`account_to_user_user_foreign`) | confirmed |
| `acquiring.account_id` | `accounts.id` | 1:N | true | YES | RESTRICT | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`acquiring_account_id_foreign`) | confirmed |
| `acquiring.invoice_id` | `invoices.id` | 1:N | true | YES | RESTRICT | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`acquiring_invoice_id_foreign`) | confirmed |
| `acquiring.payment_id` | `payments.id` | 1:N | true | YES | RESTRICT | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`acquiring_payment_id_foreign`) | confirmed |
| `acquiring.user_id` | `users.id` | 1:N | true | NO | RESTRICT | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`acquiring_user_id_foreign`) | confirmed |
| `billing_allocations.account_id` | `accounts.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_account_id_foreign`) | confirmed |
| `billing_allocations.claim_id` | `claims.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_claim_id_foreign`) | confirmed |
| `billing_allocations.created_by` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_created_by_foreign`) | confirmed |
| `billing_allocations.payment_id` | `payments.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_payment_id_foreign`) | confirmed |
| `billing_allocations.reversed_by` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_reversed_by_foreign`) | confirmed |
| `billing_allocations.service_id` | `services.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`billing_allocations_service_id_foreign`) | confirmed |
| `claim_to_objects.claim_id` | `claims.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`claim_to_objects_claim_id_foreign`) | confirmed |
| `claim_to_objects.claim_id` | `claims.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`transaction_to_objects_transaction_id_foreign`) | confirmed |
| `claims.original_claim_id` | `claims.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`claims_original_claim_id_foreign`) | confirmed |
| `claims.original_service_id` | `services.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`claims_original_service_id_foreign`) | confirmed |
| `claims.invoice_id` | `invoices.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`transactions_invoice_id_foreign`) | confirmed |
| `claims.service_id` | `services.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`transactions_service_id_foreign`) | confirmed |
| `counter_history.counter_id` | `counters.id` | 1:N | true | YES | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`counter_history_counter_id_foreign`) | confirmed |
| `counters.account_id` | `accounts.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`counters_account_id_foreign`) | confirmed |
| `invoices.account_id` | `accounts.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`invoices_account_id_foreign`) | confirmed |
| `invoices.period_id` | `periods.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`invoices_period_id_foreign`) | confirmed |
| `invoices.service_id` | `services.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`invoices_service_id_foreign`) | confirmed |
| `payment_odata_documents.exported_by` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payment_odata_documents_exported_by_foreign`) | confirmed |
| `payment_odata_documents.payment_id` | `payments.id` | 1:N | true | YES | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payment_odata_documents_payment_id_foreign`) | confirmed |
| `payment_odata_documents.transaction_id` | `payment_transactions.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payment_odata_documents_transaction_id_foreign`) | confirmed |
| `payment_transactions.claim_id` | `claims.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payment_transactions_claim_id_foreign`) | confirmed |
| `payment_transactions.payment_id` | `payments.id` | 1:N | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payment_transactions_payment_id_foreign`) | confirmed |
| `payments.account_id` | `accounts.id` | 1:N | true | YES | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payments_account_id_foreign`) | confirmed |
| `payments.invoice_id` | `invoices.id` | 1:N | true | YES | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`payments_invoice_id_foreign`) | confirmed |
| `periods.closed_by` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`periods_closed_by_foreign`) | confirmed |
| `roles_to_permissions.role` | `roles.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`roles_to_permissions_role_foreign`) | confirmed |
| `roles_to_users.role` | `roles.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`roles_to_users_role_foreign`) | confirmed |
| `roles_to_users.user` | `users.id` | N:M/pivot-link (row->target 1:N) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`roles_to_users_user_foreign`) | confirmed |
| `services.period_id` | `periods.id` | 1:N | true | NO | NO ACTION | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`services_period_id_foreign`) | confirmed |
| `ticket_comments.ticket_id` | `tickets.id` | 1:N | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`ticket_comments_ticket_id_foreign`) | confirmed |
| `ticket_comments.user_id` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`ticket_comments_user_id_foreign`) | confirmed |
| `ticket_services.category_id` | `ticket_categories.id` | 1:N | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`ticket_services_category_id_foreign`) | confirmed |
| `tickets.account_id` | `accounts.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`tickets_account_id_foreign`) | confirmed |
| `tickets.category_id` | `ticket_categories.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`tickets_category_id_foreign`) | confirmed |
| `tickets.service_id` | `ticket_services.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`tickets_service_id_foreign`) | confirmed |
| `tickets.user_id` | `users.id` | 1:N | true | YES | SET NULL | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`tickets_user_id_foreign`) | confirmed |
| `user_info.user_id` | `users.id` | 1:1 (by design; unique on user_id) | true | NO | CASCADE | NO ACTION | `information_schema.KEY_COLUMN_USAGE` + `REFERENTIAL_CONSTRAINTS` (`user_info_user_id_foreign`) | confirmed |

## Логические / ORM связи (без отдельного FK или доп. семантика)

| source | target | type | enforced_by_db | nullable | on_delete | on_update | evidence | confidence |
|---|---|---|:---:|:---:|---|---|---|---|
| `accounts.primary_user_id` | `users.id` | 1:N (optional owner link) | false | YES | n/a (no FK) | n/a | `app/Models/Account/Account.php:PRIMARY_USER_ID` (const), поле в fillable/migration `2024_06_17_172839_alter_accounts_table.php`; FK в БД отсутствует (information_schema) | confirmed |
| `counter_history.previous_id` | `counter_history.id` | 1:1 self-reference (previous reading) | false | YES | n/a | n/a | `app/Models/Counter/CounterHistory.php:84` hasOne(self,ID,PREVIOUS_ID); миграция `2025_04_18_112732_*` добавляет колонку; FK отсутствует | confirmed |
| `counter_history.counter_id` | `counters.id` | 1:N (ORM) | true | NO | NO ACTION | NO ACTION | `app/Models/Counter/CounterHistory.php` (counter relation via CounterHistoryEloquentMapper/Repository), FK `counter_history_counter_id_foreign` | confirmed |
| `counters.account_id` | `accounts.id` | 1:N | true | YES | NO ACTION | NO ACTION | `app/Models/Counter/Counter.php:79` belongsTo(Account); FK `counters_account_id_foreign` | confirmed |
| `news.id <- files.related_id (type=news)` | `files.related_id` | 1:N polymorphic-by-convention | false | YES (related_id) | n/a | n/a | `app/Models/News.php:53-58` hasMany(FileModel,RELATED_ID) where TYPE=news; `files.type` enum-like string | confirmed |
| `tickets.id <- files.related_id (type=ticket)` | `files.related_id` | 1:N polymorphic-by-convention | false | YES | n/a | n/a | `app/Models/HelpDesk/Ticket.php:134-150` hasMany(FileModel,RELATED_ID) where TYPE=ticket/ticket_result | confirmed |
| `counter_history.id <- files.related_id (type=counter_history?)` | `files.related_id` | 1:1/1:N polymorphic-by-convention (inferred) | false | YES | n/a | n/a | `app/Models/Counter/CounterHistory.php:75-79` hasOne(FileModel,RELATED_ID,ID); `FileTypeEnum` содержит типы counter/history (см. core/Domains/Files/Enums) | inferred |
| `ex_data.reference_id + type` | `accounts/users/... (polymorphic)` | 1:1 polymorphic | false | NO (reference_id) | n/a | n/a | `app/Models/Infra/ExData.php` (REFERENCE_ID, TYPE); `Account::exData()`/`User::exData()` hasOne where type=account/user (`app/Models/Account/Account.php:97-104`, `app/Models/User.php:152-159`) | confirmed |
| `history_changes.primary_id/reference_id + type` | `разные сущности (polymorphic audit)` | N:1 logical | false | YES | n/a | n/a | `app/Models/Infra/HistoryChanges.php` (PRIMARY_ID, REFERENCE_ID, TYPE); `app/Console/Commands/DB/ClearHistoryChangesTable.php` проверяет существование по type->table map | confirmed |
| `uids.entity_id + entity_type` | `разные сущности (polymorphic uid)` | 1:1 logical | false | NO | n/a | n/a | `app/Models/Infra/Uid.php` (ENTITY_ID, ENTITY_TYPE, UID) | confirmed |
| `tickets.category_id` | `ticket_categories.id` | 1:N | true (FK) | YES | SET NULL (by migration default?) / FK exists | NO ACTION | `app/Models/HelpDesk/Ticket.php:119`; FK `tickets_category_id_foreign` (on delete NO ACTION in DB) | confirmed |
| `tickets.service_id` | `ticket_services.id` | 1:N | true (FK) | YES | NO ACTION | NO ACTION | `app/Models/HelpDesk/Ticket.php:124`; FK `tickets_service_id_foreign` | confirmed |
| `files.parent_id` | `files.id (self)` | 1:N self-reference (folder/file tree) | false | YES | n/a | n/a | `app/Models/Files/FileModel.php` PARENT_ID; миграция `2026_06_20_000001_merge_parent_id_into_related_id.php`; FK отсутствует | inferred |
| `file_folders.parent_id` | `file_folders.id (self)` | 1:N self-reference | false | YES | n/a | n/a | `app/Models/File/FolderModel.php` PARENT_ID; FK отсутствует | inferred |
| `payments.created_by/verified_by` | `users.id` | 1:N logical | false | YES | n/a | n/a | `app/Models/Billing/Payment.php` CREATED_BY/VERIFIED_BY (bigint); FK отсутствует в schema | confirmed |
| `claims.created_by` | `users.id` | 1:N logical | false | YES | n/a | n/a | `app/Models/Billing/Claim.php` CREATED_BY; FK отсутствует | confirmed |
| `counter_history.user_id` | `users.id` | 1:N logical | false | YES | n/a | n/a | `app/Models/Counter/CounterHistory.php` USER_ID; FK отсутствует | confirmed |
| `account_to_user.account` | `accounts.id` | N:M pivot (part of composite PK) | true | NO | CASCADE | NO ACTION | `app/Models/Account/AccountToUser.php`; FK `account_to_user_account_foreign` | confirmed |
| `account_to_user.user` | `users.id` | N:M pivot | true | NO | CASCADE | NO ACTION | FK `account_to_user_user_foreign` | confirmed |
| `roles_to_users.role/user` | `roles.id/users.id` | N:M pivot | true | NO | CASCADE | NO ACTION | `app/Models/Access/Role.php:44-52` belongsToMany; FKs present | confirmed |
| `roles_to_permissions.role` | `roles.id` | 1:N (permissions per role) | true | NO | CASCADE | NO ACTION | `app/Models/Access/Role.php:54-57`; FK present | confirmed |
| `claim_to_objects.claim_id` | `claims.id` | 1:N (object links per claim) | true | NO | CASCADE | NO ACTION | `app/Models/Billing/ClaimToObject.php:32-35`; FK present; дублирующее имя FK `transaction_to_objects_transaction_id_foreign` также присутствует (исторический rename) | confirmed |

## JOIN-связи в коде (evidence)

| join | evidence |
|---|---|
| `invoices.account_id` -> `accounts.id` (INNER JOIN) | `app/Repositories/Billing/InvoiceEloquentRepository.php:58` |
| `payments.account_id` -> `accounts.id` (LEFT JOIN) | `app/Repositories/Billing/PaymentEloquentRepository.php:76` |
| `users.id` -> `user_info.user_id` (LEFT JOIN) | `app/Repositories/User/UserEloquentRepository.php:127` |

## Pivot / полиморфные / нестандартные ключи (сводка)
- Pivot-таблицы: `account_to_user` (composite PK `account+user`, extra: `fraction`,`ownerDate`), `roles_to_users` (composite PK `role+user`), `roles_to_permissions` (composite PK `role+permission`).
- Polymorphic-by-convention: `files.related_id + files.type` -> news/tickets/counter_history (и др. по `FileTypeEnum`); `ex_data.reference_id + ex_data.type` -> account/user; `history_changes.primary_id/reference_id + type`; `uids.entity_id + entity_type`.
- Self-references: `counter_history.previous_id -> counter_history.id` (no FK), `claims.original_claim_id -> claims.id` (FK SET NULL), `files.parent_id`/`file_folders.parent_id` (no FK).
- Нестандартные FK-имена: `claim_to_objects` содержит FK `transaction_to_objects_transaction_id_foreign` (историческое имя после rename transactions->claims).
