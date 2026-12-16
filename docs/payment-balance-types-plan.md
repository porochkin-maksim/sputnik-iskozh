# План: разделение типов и интеграция с 1С

Документ фиксирует архитектуру разделения платежей/транзакций по типам и интеграцию с 1С (OData).
Это ранний вариант проекта. Старый экспорт отключён. См. [актуальный план обмена](billing-implementation-plan.md) и [результаты исследования OData](1c-odata-payments.md).

## Маппинг типов → 1С

| Тип транзакции | Значение | basis документа | GUID основания (живой справочник, 28.08.2026) |
|---|---|---|---|
| PROCEEDS | 1 | `proceeds` | `f2bf9c16` — «Членские взносы» (нераспределённый остаток) |
| MEMBERSHIP | 2 | `membership` | `f2bf9c16` — «Членские взносы» |
| ELECTRIC | 3 | `electric` | `217cb656` — «Электроэнергия» (операция `ПрочееРасчетыСКонтрагентами` + договор `c33ef7d8`) |
| TARGET | 4 | `target` | по услуге: субботник `5957a79c`, ремонт дорог `a0ee5264`, утилизация отходов `fab59dac`, газовая труба `d3c8f224` |

> **Ключевое**: GUID основания/операции/договора/статьи **не зашиты в код** — они хранятся на услуге (`services.odata_*`) и выбираются из живых справочников 1С. Глобальные GUID (организация/счёт/контрагент) и дефолты «Прочих поступлений» — в `storage/app/odata-config.json` (`ODataConfigService`). Fallback при пустых полях **отсутствует**: не заполнено — выгрузка не происходит (документ ERROR).

## Ключевые решения

1. Тип хранится на `payment_transactions` (`type` unsignedTinyInt nullable). `null` = нераспределено.
2. Баланс — один: сумма нераспределённых транзакций (`claim_id IS NULL`).
3. Тип проставляется автоматически при распределении: `claim.service.type` → `MEMBERSHIP | ELECTRIC | TARGET`.
4. Пул неразмещённых средств — один общий.
5. `$balance$` = `getUnallocatedBypaymentIds($paymentIds)->getTotalCost()`.
6. **Ключи 1С — на услуге** (`services`): `odata_operation`, `odata_basis_key`, `odata_contract_key`, `odata_article_key`. Новый целевой в 1С → «Синхронизировать с 1С» → выбрали основание → сохранили (без правок кода). Глобальные GUID (организация/счёт/контрагент) и дефолты «Прочих поступлений» — в `storage/app/odata-config.json` (`ODataConfigService`, файл автосоздаётся).
7. **Кэш справочников 1С** — `storage/app/odata-references.json` (`{updated_at, основания, договоры, статьи, операции}`); читается без запроса; обновление — кнопкой.
8. **Выгрузка только по кнопке** (глобальная по опции `ODATA_EXPORT_FROM` + по-платёжная). 1 транзакция = 1 документ.
9. `НазначениеПлатежа` — человекочитаемый текст (имя услуги/клейма, иначе имя/комментарий платежа).
10. **Счёт учёта не отправляем** (1С подставляет сама по операции: `75e17f76` / `75e17f28`). Статья — из услуги, если задана.
11. Мониторинг ошибок: email админам (однократно на документ) + счётчик в админ-дашборде.

## Реализовано ✅

### Типы и распределение
- `PaymentSourceTypeEnum` (PROCEEDS=1 … TARGET=4), `PaymentExportStatusEnum` (NONE=0/EXPORTED=1/ERROR=2)
- Колонка `payment_transactions.type`; `TransactionEntity` (+`type`), модель `Transaction`, `TransactionEloquentMapper`
- `PayCommand` / `RecalcClaimsPaidCommand` — проставление типа при распределении

### Выгрузка в 1С
- Таблица `payment_odata_documents` (+ `exported_by`)
- `ODataApi` / `ODataLocator` / `ODataConfig` / `ODataGatewayInterface` — `postDocument / patchDocument / deleteDocument / list / metadata`
- `ExportPaymentToODataCommand` — `exportPending / exportPayment / exportSingle($doc, ?ServiceEntity) / deleteForPayment`; payload сервис-драйв; статья из услуги; счёт авто
- Репозиторий `OdataDocumentEloquentRepository` (+ `getById`, `getErrorCount`)
- Кнопки выгрузки: глобальная и по-платёжная; колонка «1С» в таблице платежей (бейдж «В 1С» / кнопка, при ERROR — красная с тултипом)
- Опция `ODATA_EXPORT_FROM` (id=4) + бэкфилл `paid_at`
- Запрет удаления выгруженного платежа

### Ключи 1С на услуге + справочники
- Миграция `services`: `odata_operation`, `odata_basis_key`, `odata_contract_key`, `odata_article_key` + бэкфилл (electric: операция+основание+договор; membership: основание)
- `ServiceEntity` / `ServiceEloquentMapper` / модель; `SaveCommand` / `SaveValidator` / `ServiceController::save` / `ServiceResource`
- `ODataReferenceService` — кэш справочников (основания/договоры/статьи/операции) + роуты `odata-references[/sync]`
- `ServiceEditDialog.vue` + `ServiceOdataSettings.vue` — селекты «Операция / Основание / Договор / Статья» + кнопка «Синхронизировать с 1С»

### Мониторинг и UX
- Уведомление об ошибке: `ODataExportErrorEmail` / `NotifyAboutODataExportErrorCommand` / `NotifyAboutODataExportErrorJob`
- Счётчик «ошибок 1С» в `AdminDashboardController::cards()` + бейдж в `DashboardCards.vue`
- `PaymentResource.odataError` — тултип текста ошибки на кнопке выгрузки
- Чекбокс «Подтверждён» в диалоге платежа (disabled после подтверждения)

### Документация
- `docs/1c-odata-payments.md` — актуализирован (живые GUID, селекты, кэш, правила статья/счёт)

## Осталось реализовать

### 19. Автовыгрузка эквайринга после верификации (будущее)
По концепции п.7 «Эквайринг — автоматически (через „Прочие поступления“)». Сейчас выгрузка только по кнопке.

## Жизненный цикл типа транзакции

```
Создание платежа
  → PaymentFactory::makeDefault() → без type (null)
  → saveWithTransaction() → Transaction(type=null)

Распределение на claim (PayCommand::consumeUnallocated / RecalcClaimsPaidCommand)
  → claim.service.type → resolveTypeFromClaim()
  → tx.setType(PaymentSourceTypeEnum::MEMBERSHIP|ELECTRIC|TARGET)
  → tx.setClaimId(claimId)
  → transactionService->save(tx)
```

## Таблица `payment_odata_documents`

| Поле | nullable | Смысл |
|---|---|---|
| `payment_id` | да | «Прочие поступления» на уровне платежа |
| `transaction_id` | да | Распределённая транзакция (1 документ на транзакцию) |
| `direction` | нет | `incoming` |
| `basis` | нет | `proceeds` / `membership` / `electric` / `target` |
| `odata_ref_key` | unique | GUID документа 1С |
| `odata_number` | да | Номер документа в 1С |
| `odata_status` | нет | 0=не выгружен, 1=выгружен, 2=ошибка |
| `odata_error` | да | Текст ошибки |
| `cost` | нет | Сумма этой части |
| `exported_at` | да | Когда выгружено |
| `exported_by` | да | Кто выгрузил |

Ограничение: `(payment_id IS NOT NULL) XOR (transaction_id IS NOT NULL)` — ровно одна ссылка.

## Ключевые GUID 1С (живой справочник, 28.08.2026)

| Что | GUID |
|---|---|
| Основание «Членские взносы» | `f2bf9c16-9e4f-11f1-8d4a-fa163ec23a57` |
| Основание «Добровольное участие в работах по благоустройству (субботник)» | `5957a79c-97cb-11f1-9c40-fa163ec23a57` |
| Основание «Ремонт дорог» | `a0ee5264-97ca-11f1-9c40-fa163ec23a57` |
| Основание «Утилизация отходов» | `fab59dac-9e50-11f1-8d4a-fa163ec23a57` |
| Основание «Финансирование работ по прокладке газовой трубы» | `d3c8f224-97cb-11f1-9c40-fa163ec23a57` |
| Основание «Электроэнергия» | `217cb656-9e50-11f1-8d4a-fa163ec23a57` |
| Договор «Электроэнергия» | `c33ef7d8-a170-11f1-8d4a-fa163ec23a57` |
| Договор «Членский взнос» | `237f6da4-97d4-11f1-9c40-fa163ec23a57` |
| Статья «Получение целевого финансирования» | `4699312c-9e5e-11f1-8d4a-fa163ec23a57` |
| Статья «Прочие поступления» | `46939064-9e5e-11f1-8d4a-fa163ec23a57` |
| Контрагент «Садоводы» | `537f3502-97ca-11f1-9c40-fa163ec23a57` |
| Организация СНТ | `8db17efe-97c7-11f1-9c40-fa163ec23a57` |
| Расчётный счёт (ВТБ) | `cab01892-97c7-11f1-9c40-fa163ec23a57` |
