# Этап 1: Домен Allocation — план реализации

## Статус: ✅ Выполнен

## Цель
Добавить домен `Allocation` без переключения существующего кода. Создать таблицу `billing_allocations`, неизменяемые записи списаний, `BalanceService` и `AllocationService` с инвариантами 1–6. FIFO-планирование.

## Файлы

### Домен (`core/Domains/Billing/Allocation/`)
- `AllocationEntity.php` — поля: `id`, `paymentId`, `claimId`, `claimName`, `accountId`, `amount`, `serviceId` (настоящая услуга начисления, заменила `type` 14.11.2026), `createdAt`, `createdBy`, `reversedAt`, `reversedBy`, `isLocked`, `sourceTransactionId`. Методы: `isReversed()`, `isLocked()`, `reverse()`.
- `AllocationCollection.php` — `getActive()`, `getTotalAmount()`, суммы по payment/claim/account.
- `AllocationRepositoryInterface.php` — `search`, `save`, `getById`, `getActiveAllocatedSumBy*`, `hasActiveBy*`, `lockByClaimIds`.
- `AllocationSearcher.php` — фильтры по payment/claim/account/active, with-relations.
- `AllocationSearchResponse.php` — extends `BaseSearchResponse`.
- `AllocationService.php` — `allocate()`, `reverse()`, `planFifo()` (чистый расчёт, без БД).
- `BalanceService.php` — `getBalance(accountId)`, `getFreeAmount(paymentId)`.

### Инфраструктура
- Миграция `2026_11_13_000001_create_billing_allocations_table.php`
- `app/Models/Billing/Allocation.php`
- `app/Repositories/Billing/AllocationEloquentRepository.php`
- `app/Repositories/Billing/AllocationEloquentMapper.php`
- `database/factories/Billing/AllocationFactory.php`
- Биндинг в `app/Providers/BindingProvider.php`

### Модификация существующего файла
- `core/Domains/Billing/Payment/PaymentCollection.php` — добавить `sortByPaidAt()`

## Схема таблицы `billing_allocations`
```
id, account_id (FK accounts, restrict), payment_id (FK payments, nullable, nullOnDelete),
claim_id (FK claims, nullable, nullOnDelete), claim_name (string nullable),
amount (decimal 20,2), type (unsignedTinyInteger — PaymentSourceTypeEnum),
source_transaction_id (unique nullable, без FK),
created_at, created_by (FK users, nullable, nullOnDelete),
reversed_at (nullable), reversed_by (FK users, nullable, nullOnDelete),
is_locked (bool default false)

Индексы: (account_id, reversed_at), (payment_id, reversed_at), (claim_id, reversed_at)
```

## Инварианты (проверяются в домене)
1. `amount > 0`; `reversed_at` проставляется один раз
2. Σ активных списаний по платежу ≤ `payment.cost`
3. Σ активных списаний по начислению ≤ `claim.cost`
4. Списание только из подтверждённого платежа того же лицевого счёта
5. Сторно заблокированного (`is_locked`) запрещено
6. Один общий баланс на лицевой счёт

## Тесты
- `tests/Unit/Domains/Billing/Allocation/AllocationEntityTest.php` — reverse, locked, double-reverse
- `tests/Unit/Domains/Billing/Allocation/AllocationServiceTest.php` — инварианты 2–4, save
- `tests/Unit/Domains/Billing/Allocation/AllocationServiceFifoTest.php` — FIFO по paid_at/id
- `tests/Unit/Domains/Billing/Allocation/BalanceServiceTest.php` — balance/free amount
- `tests/Feature/Billing/AllocationRepositoryTest.php` — миграция, суммы, unique source_transaction_id, удаление claim

## Порядок TDD
1. Падающие unit-тесты → entity, service, balance
2. Repository interface + searcher + search response
3. Миграция → модель → mapper → репозиторий → биндинг
4. Feature-тест репозитория
5. `make architecture`, `php -l`, точечный запуск тестов

## Границы этапа 1
- Не трогать: `PayCommand`, `RecalcClaimsPaidCommand`, `ResetPeriodPaymentsCommand`, `ClosePeriodCommand`, `PaymentTransactionService`, контроллеры, UI, 1С
- Не добавлять `SELECT … FOR UPDATE` (этап 3)
- Не переключать чтение баланса (этап 4)