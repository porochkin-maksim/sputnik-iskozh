# 06. Наблюдения и расхождения (только факты)

Без рекомендаций и без приоритезации. Каждый пункт снабжён evidence.

## Структура / схема

1. **Модель `Billing/Transaction` мапится на таблицу `payment_transactions` (именная асимметрия).**
   - Evidence: `app/Models/Billing/Transaction.php` (`TABLE = 'payment_transactions'`), `core/Domains/Billing/Transaction/*`, `app/Repositories/Billing/TransactionEloquentRepository.php`, таблица `payment_transactions` в БД.

2. **Исторический rename transactions→claims отражён в именах ограничений/кода.**
   - Evidence: миграция `2025_04_05_000000_rename_transactions_to_claims.php`; в БД FK `claim_to_objects.transaction_to_objects_transaction_id_foreign` (`information_schema`); модель/таблица уже `claims/claim_to_objects`.

3. **`accounts.balance` хранится как `double`, а денежные поля billing — `decimal(10,2)`.**
   - Evidence: `01-schema.yaml` (`accounts.balance` type double; `payments.cost`, `invoices.*`, `claims.cost`, `billing_allocations.amount` decimal(10,2)); `app/Models/Account/Account.php` cast `BALANCE => CAST_FLOAT`.

4. **`accounts.sort_value` — varchar в БД, но integer-cast в модели.**
   - Evidence: `01-schema.yaml` (`accounts.sort_value` varchar(255), nullable); `app/Models/Account/Account.php:74-76` (`SORT_VALUE => self::CAST_INTEGER`), default property `''`.

5. **`claims.cost` nullable в БД, но в модели cast как float.**
   - Evidence: `01-schema.yaml` (`claims.cost` decimal(10,2) nullable); `app/Models/Billing/Claim.php:73-80` (`COST => CAST_FLOAT`).

6. **Таблицы без Eloquent-модели в `app/Models`.**
   - Evidence: в БД есть `failed_jobs`, `jobs`, `migrations`, `password_reset_tokens`, `password_resets`, `personal_access_tokens`; соответствующих моделей нет (скан `app/Models/**`).

7. **Таблицы/модели с неоднозначным соответствием домену Folder/Files.**
   - Evidence: `app/Models/File/FolderModel.php` (namespace File) мапится на `file_folders`; репозиторий/домен — `Folders` (`app/Repositories/Folders/*`, `core/Domains/Folders/*`).

8. **`payment_odata_documents` не имеет отдельного mapper-класса в репозитории (в отличие от остальных доменов).**
   - Evidence: есть `app/Repositories/Billing/OdataDocumentEloquentRepository.php`, но нет `*OdataDocument*Mapper.php`; другие billing сущности имеют пары Repository+Mapper.

## Ключи / целостность

9. **Логические ссылки без FK (по схеме).**
   - Evidence (information_schema: FK отсутствуют): `accounts.primary_user_id -> users.id` (колонка есть), `counter_history.previous_id -> counter_history.id`, `counter_history.user_id -> users.id`, `claims.created_by -> users.id`, `payments.created_by/verified_by -> users.id`, `files.parent_id` (self), `file_folders.parent_id` (self), polymorphic `files.related_id/type`, `ex_data.reference_id/type`, `history_changes.primary_id/reference_id/type`, `uids.entity_id/entity_type`.

10. **`account_to_user` имеет составной PK, но не имеет surrogate `id` и timestamps по смыслу частично неполные (только created_at/updated_at есть, но нет updated-by semantics).**
    - Evidence: `01-schema.yaml` (`account_to_user` PK `[account,user]`, columns account/user/fraction/ownerDate/created_at/updated_at`).

11. **Смешение соглашений именования FK/колонок в access/pivot.**
    - Evidence: `roles_to_users.role/user`, `roles_to_permissions.role/permission`, `account_to_user.account/user` vs `*_id` в остальных таблицах.

12. **Дублирующее/историческое имя FK на `claim_to_objects`.**
    - Evidence: `information_schema` показывает `claim_to_objects_claim_id_foreign` и `transaction_to_objects_transaction_id_foreign` на ту же таблицу/колонку (`claim_to_objects.claim_id -> claims.id`).

13. **`counters.account_id` nullable при наличии FK на accounts.**
    - Evidence: `01-schema.yaml` (`counters.account_id` nullable YES, FK `counters_account_id_foreign` ON DELETE NO ACTION).

14. **Разные политики ON DELETE для денежных/связанных сущностей.**
    - Evidence: `acquiring.*_id` FKs = RESTRICT; `payments.invoice_id/account_id` = NO ACTION; `claims.invoice_id/service_id` = NO ACTION; `billing_allocations.payment_id/claim_id` = SET NULL; `payment_transactions.payment_id` = CASCADE; `payment_odata_documents.payment_id` = CASCADE.

## Данные / использование

15. **Прямые обращения к БД в обход репозиториев есть (в т.ч. DB::table/raw SQL).**
    - Evidence: `app/Repositories/Access/RoleEloquentRepository.php` (DB::table roles_to_permissions/roles_to_users), `app/Repositories/Account/AccountEloquentRepository.php` (DB::table account_to_user), `app/Console/Commands/Billing/MigrateAllocations.php` (DB::select), `app/Console/Commands/DB/ResetAutoIncrement.php` (DB::statement/select), `app/Console/Commands/DB/ClearHistoryChangesTable.php` (DB::raw).

16. **Auth-контроллеры обновляют `users.logged_in_at` напрямую через Eloquent, минуя UserRepository.**
    - Evidence: `app/Http/Controllers/Auth/LoginController.php:30,46`, `app/Http/Controllers/Auth/SetPasswordController.php:73`.

17. **`UserInfo` присоединяется к users через LEFT JOIN по `user_id` (нет FK-уникальной гарантии в коде маппинга кроме schema unique).**
    - Evidence: `app/Repositories/User/UserEloquentRepository.php:127` LEFT JOIN; schema: `user_info.user_id` unique + FK.

18. **Полиморфные поля без DB-enforced FK используются широко (`files.related_id/type`, `ex_data.reference_id/type`, `history_changes.primary_id/reference_id/type`, `uids.entity_id/entity_type`).**
    - Evidence: модельные связи/поля в `app/Models/Files/FileModel.php`, `app/Models/Infra/ExData.php`, `app/Models/Infra/HistoryChanges.php`, `app/Models/Infra/Uid.php`; отсутствие FK в `information_schema`.

19. **Таблицы с потенциально слабой наблюдаемостью в кодовом скане (нужна ручная проверка runtime usage).**
    - Evidence: быстрый скан имени модели/таблицы дал мало/ноль прямых совпадений для `sent_emails`, `options` (кроме репозитория/миграций), `password_resets`, `personal_access_tokens`, `jobs/failed_jobs` — но они инфраструктурные/Laravel.

20. **Миграции содержат data-fix/destructive операции (не только schema).**
    - Evidence: имена/наличие `*_fill_*`, `*_fix_*`, `*_truncate*`, `*_merge_*`, `*_remove_*` (например `2026_06_16_000001_fill_payment_account_id.php`, `2026_06_20_000001_merge_parent_id_into_related_id.php`, `2026_11_14_000003_fix_original_service_of_debt_claims.php`, `2025_08_24_184337_fill_data_in_payments_table.php`).

21. **`billing_allocations` введены недавно (миграции 2026_11_14_*), есть консольная миграция данных.**
    - Evidence: `database/migrations/2026_11_13_000001_create_billing_allocations_table.php`, `2026_11_14_*`; `app/Console/Commands/Billing/MigrateAllocations.php`.

22. **Несколько полей `is_locked` используются как бизнес-флаг блокировки периода/документа (не DB lock).**
    - Evidence: `invoices.is_locked`, `claims.is_locked`, `payment_transactions.is_locked`; массовые updates в `InvoiceEloquentRepository.php`, `ClaimEloquentRepository.php`, `TransactionEloquentRepository.php`.

23. **Дублирование числовых значений на разных уровнях (по схеме/назначению полей).**
    - Evidence: `invoices.cost/payed/debt/advance_payment` и агрегируемые `claims.cost` + `payments.cost`/`billing_allocations.amount`; `accounts.balance` отдельное поле. Источник истины для баланса требует доменного подтверждения (см. 05).

24. **Nullable/FK комбинации допускают "осиротевшие" бизнес-ссылки при SET NULL/nullable без FK.**
    - Evidence: `payments.invoice_id` nullable + FK NO ACTION; `counter_history.claim_id` nullable без FK; `claims.original_*` SET NULL; `payment_odata_documents.transaction_id` SET NULL.

## Проверки покрытия

25. **DB-схема подтверждена live-метаданными; соответствие каждой миграции фактической истории применения не проверялось.**
    - Evidence: использован `information_schema` (live DB 8.0.32); таблица `migrations` присутствует (89 строк по information_schema), но построчное сравнение с файлами миграций не выполнялось.
