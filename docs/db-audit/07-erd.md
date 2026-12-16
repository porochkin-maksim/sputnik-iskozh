# 07. ER-диаграммы (Mermaid)

Легенда:
- `PK/FK/UK` — по фактической схеме БД (`01-schema.yaml`).
- `PHYS` — физическая FK в БД (confirmed). `LOG` — логическая связь (нет FK в БД, evidence в `02-relations.md`).
- Диаграммы отражают ключевые поля/связи; полные колонки — в `01-schema.yaml`.

## 1. Общая (ключевые сущности)

```mermaid
erDiagram
    users ||--o| user_info : "PHYS users.id<-user_info.user_id"
    users ||--o{ roles_to_users : "PHYS users.id<-roles_to_users.user"
    roles ||--o{ roles_to_users : "PHYS roles.id<-roles_to_users.role"
    roles ||--o{ roles_to_permissions : "PHYS roles.id<-roles_to_permissions.role"

    users ||--o{ account_to_user : "PHYS users.id<-account_to_user.user"
    accounts ||--o{ account_to_user : "PHYS accounts.id<-account_to_user.account"
    accounts ||--o{ counters : "PHYS accounts.id<-counters.account_id"
    accounts ||--o{ invoices : "PHYS accounts.id<-invoices.account_id"
    accounts ||--o{ payments : "PHYS accounts.id<-payments.account_id"
    accounts ||--o{ acquiring : "PHYS accounts.id<-acquiring.account_id"
    accounts ||--o{ billing_allocations : "PHYS accounts.id<-billing_allocations.account_id"
    accounts ||--o{ tickets : "PHYS accounts.id<-tickets.account_id"

    periods ||--o{ services : "PHYS periods.id<-services.period_id"
    periods ||--o{ invoices : "PHYS periods.id<-invoices.period_id"
    services ||--o{ invoices : "PHYS services.id<-invoices.service_id"
    invoices ||--o{ claims : "PHYS invoices.id<-claims.invoice_id"
    services ||--o{ claims : "PHYS services.id<-claims.service_id"
    invoices ||--o{ payments : "PHYS invoices.id<-payments.invoice_id"
    payments ||--o{ payment_transactions : "PHYS payments.id<-payment_transactions.payment_id"
    claims ||--o{ payment_transactions : "PHYS claims.id<-payment_transactions.claim_id"
    payments ||--o{ billing_allocations : "PHYS payments.id<-billing_allocations.payment_id"
    claims ||--o{ billing_allocations : "PHYS claims.id<-billing_allocations.claim_id"
    services ||--o{ billing_allocations : "PHYS services.id<-billing_allocations.service_id"
    payments ||--o{ acquiring : "PHYS payments.id<-acquiring.payment_id"
    invoices ||--o{ acquiring : "PHYS invoices.id<-acquiring.invoice_id"
    users ||--o{ acquiring : "PHYS users.id<-acquiring.user_id"

    claims ||--o{ claim_to_objects : "PHYS claims.id<-claim_to_objects.claim_id"
    claims ||--o{ claims : "PHYS claims.id<-claims.original_claim_id"
    services ||--o{ claims : "PHYS services.id<-claims.original_service_id"

    counters ||--o{ counter_history : "PHYS counters.id<-counter_history.counter_id"

    users {
        bigint id PK
        string email UK
        datetime deleted_at
    }
    accounts {
        bigint id PK
        string number
        double balance
        bool is_invoicing
        bigint primary_user_id "LOG->users.id (no FK)"
    }
    periods {
        bigint id PK
        date begin end
        bool is_closed
        bigint closed_by FK
    }
    services {
        bigint id PK
        bigint period_id FK
        string type
        decimal cost
    }
    invoices {
        bigint id PK
        bigint account_id FK
        bigint period_id FK
        bigint service_id FK
        string type
        decimal cost payed debt advance_payment rounding
        bool is_locked
    }
    claims {
        bigint id PK
        bigint invoice_id FK
        bigint service_id FK
        bigint original_claim_id FK
        bigint original_service_id FK
        decimal tariff quantity cost
        bool is_paid is_locked
        bigint created_by "LOG->users.id"
    }
    payments {
        bigint id PK
        bigint account_id FK
        bigint invoice_id FK
        string type source status
        decimal cost
        bool verified
        bigint created_by verified_by "LOG->users.id"
    }
    billing_allocations {
        bigint id PK
        bigint account_id FK
        bigint payment_id FK
        bigint claim_id FK
        bigint service_id FK
        decimal amount
        bool is_reversed
    }
```

## 2. Домен Billing (детально)

```mermaid
erDiagram
    accounts ||--o{ invoices : "PHYS"
    periods ||--o{ invoices : "PHYS"
    services ||--o{ invoices : "PHYS service_id nullable"
    invoices ||--o{ claims : "PHYS"
    services ||--o{ claims : "PHYS service_id"
    services ||--o{ claims : "PHYS original_service_id"
    claims ||--o{ claims : "PHYS original_claim_id"
    claims ||--o{ claim_to_objects : "PHYS CASCADE"
    invoices ||--o{ payments : "PHYS nullable"
    accounts ||--o{ payments : "PHYS"
    payments ||--o{ payment_transactions : "PHYS CASCADE"
    claims ||--o{ payment_transactions : "PHYS SET NULL"
    payments ||--o{ payment_odata_documents : "PHYS CASCADE"
    payment_transactions ||--o{ payment_odata_documents : "PHYS SET NULL"
    users ||--o{ payment_odata_documents : "PHYS exported_by SET NULL"
    accounts ||--o{ acquiring : "PHYS RESTRICT"
    invoices ||--o{ acquiring : "PHYS RESTRICT"
    payments ||--o{ acquiring : "PHYS RESTRICT"
    users ||--o{ acquiring : "PHYS RESTRICT"
    accounts ||--o{ billing_allocations : "PHYS NO ACTION"
    payments ||--o{ billing_allocations : "PHYS SET NULL"
    claims ||--o{ billing_allocations : "PHYS SET NULL"
    services ||--o{ billing_allocations : "PHYS NO ACTION"
    users ||--o{ billing_allocations : "PHYS created_by SET NULL"
    users ||--o{ billing_allocations : "PHYS reversed_by SET NULL"
    users ||--o{ periods : "PHYS closed_by SET NULL"

    claims {
        bigint id PK
        bigint invoice_id FK
        bigint service_id FK
        decimal tariff
        decimal quantity
        decimal cost
        bool is_paid
        bool is_locked
        bigint original_service_id FK
        bigint original_claim_id FK
        bigint created_by "LOG no FK"
    }
    payment_transactions {
        bigint id PK
        bigint payment_id FK
        bigint claim_id FK
        string type
        decimal cost
        bool is_locked
    }
    billing_allocations {
        bigint id PK
        bigint account_id FK
        bigint payment_id FK
        bigint claim_id FK
        bigint service_id FK
        decimal amount
        bool is_reversed
        datetime reversed_at
    }
    acquiring {
        bigint id PK
        bigint account_id FK
        bigint user_id FK
        bigint invoice_id FK
        bigint payment_id FK
        decimal cost
        string status
    }
    payment_odata_documents {
        bigint id PK
        bigint payment_id FK
        bigint transaction_id FK
        string status
        bigint exported_by FK
    }
```

## 3. Домен Account / User / Access

```mermaid
erDiagram
    users ||--o| user_info : "PHYS CASCADE"
    users ||--o{ roles_to_users : "PHYS CASCADE"
    roles ||--o{ roles_to_users : "PHYS CASCADE"
    roles ||--o{ roles_to_permissions : "PHYS CASCADE"
    users ||--o{ account_to_user : "PHYS CASCADE"
    accounts ||--o{ account_to_user : "PHYS CASCADE"
    users ||--o{ ex_data : "LOG ex_data.reference_id+type=user"
    accounts ||--o{ ex_data : "LOG ex_data.reference_id+type=account"
    users ||--o{ accounts : "LOG accounts.primary_user_id (no FK)"

    users {
        bigint id PK
        string email UK
        string phone UK
        datetime logged_in_at
        datetime deleted_at
    }
    user_info {
        bigint id PK
        bigint user_id FK_UK
        bool notify_news notify_billing notify_service
    }
    accounts {
        bigint id PK
        string number UK
        double balance
        bigint primary_user_id "LOG"
        varchar sort_value
    }
    account_to_user {
        bigint account PK_FK
        bigint user PK_FK
        double fraction
        date ownerDate
    }
    roles {
        bigint id PK
        string name UK
    }
    roles_to_permissions {
        bigint role PK_FK
        string permission PK
    }
```

## 4. Домен Counters / CounterHistory

```mermaid
erDiagram
    accounts ||--o{ counters : "PHYS account_id"
    counters ||--o{ counter_history : "PHYS counter_id"
    counter_history ||--o| counter_history : "LOG previous_id (no FK)"
    counter_history ||--o| files : "LOG files.related_id+type (counter history) inferred"
    users ||--o{ counter_history : "LOG user_id (no FK)"
    claims ||--o{ counter_history : "LOG claim_id (no FK)"

    counters {
        bigint id PK
        bigint account_id FK_nullable
        enum type "water|electricity"
        string number
        bool is_invoicing
        decimal limit over_limit_cost
        datetime deleted_at
    }
    counter_history {
        bigint id PK
        bigint counter_id FK
        decimal value previous
        bigint previous_id "LOG self"
        date date
        bigint file_id "LOG"
        bigint user_id "LOG"
        bigint claim_id "LOG"
        bool is_verified
    }
```

## 5. Домен HelpDesk + Files/News (полиморфные вложения)

```mermaid
erDiagram
    ticket_categories ||--o{ ticket_services : "PHYS CASCADE"
    ticket_categories ||--o{ tickets : "PHYS NO ACTION/nullable"
    ticket_services ||--o{ tickets : "PHYS NO ACTION/nullable"
    users ||--o{ tickets : "PHYS SET NULL"
    accounts ||--o{ tickets : "PHYS SET NULL"
    tickets ||--o{ ticket_comments : "PHYS CASCADE"
    users ||--o{ ticket_comments : "PHYS SET NULL"
    tickets ||--o{ files : "LOG files.related_id+type=ticket/ticket_result"
    news ||--o{ files : "LOG files.related_id+type=news"
    file_folders ||--o{ files : "LOG folder_id (no FK)"
    file_folders ||--o{ file_folders : "LOG parent_id self (no FK)"
    files ||--o{ files : "LOG parent_id self (no FK)"

    tickets {
        bigint id PK
        bigint user_id FK
        bigint account_id FK
        bigint category_id FK
        bigint service_id FK
        string status
    }
    files {
        bigint id PK
        string type
        bigint related_id "LOG polymorphic"
        bigint folder_id "LOG"
        bigint parent_id "LOG self"
        string name path ext
    }
    news {
        bigint id PK
        string title
        datetime published_at
        datetime deleted_at
    }
```

## 6. Междоменные связи (сводка)

```mermaid
erDiagram
    accounts ||--o{ invoices : "Billing"
    accounts ||--o{ payments : "Billing"
    accounts ||--o{ counters : "Counter"
    accounts ||--o{ tickets : "HelpDesk"
    accounts ||--o{ acquiring : "Billing/Acquiring"
    accounts ||--o{ billing_allocations : "Billing/Allocation"
    users ||--o{ account_to_user : "Account membership"
    users ||--o{ roles_to_users : "Access"
    users ||--o{ history_changes : "Audit actor LOG"
    users ||--o{ tickets : "HelpDesk author"
    users ||--o{ acquiring : "Billing initiator"
    users ||--o{ periods : "Billing closed_by"
    claims ||--o{ counter_history : "Counter->Billing link LOG"
    files ||--o{ news : "Content attachment LOG"
    files ||--o{ tickets : "HelpDesk attachment LOG"
    files ||--o{ counter_history : "Counter evidence LOG"
    ex_data ||--o{ accounts : "Infra extension LOG"
    ex_data ||--o{ users : "Infra extension LOG"
```

Примечание: диаграмма 6 — концептуальная (направления упрощены для читаемости); фактические cardinalities и FK-статус см. `02-relations.md`.
