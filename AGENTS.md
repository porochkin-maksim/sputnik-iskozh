# Инструкции для агента

## Non-negotiable
- Docker/Sail/Make only. Никогда не использовать локальные `php`, `composer`, `yarn`, `npm`, `node`, `vite`.
- Не игнорировать dirty worktree.
- Общаться и рассуждать **только на русском языке**.

## Чтение документации (загружать только релевантное)
**Базовый набор — каждая задача:**
- `docs/agents/rules/00-core.md` — PHP 8.4 стандарты, PSR-12, именование, типизация
- `docs/agents/agent-rules.md` — правила агента (backend/frontend/billing, проверки)
- `docs/agents/rules/01-task-preflight.md` — preflight checklist

**Дополнительно — только если задача относится к области:**
- Backend/DDD: `docs/ARCHITECTURE.md`, `docs/agents/rules/architecture-standards.md`
- Создание домена (`make create-domain`): `docs/agents/rules/domain-blueprint.md`
- Frontend (Vue): `docs/FRONTEND_ARCHITECTURE.md` (индекс + срезы в `docs/agents/frontend/`), `docs/FRONTEND_STANDARDIZATION_PLAN.md` — только для задач по стандартизации/рефактору frontend
- Billing: `docs/billing-invoice-model.md`, `docs/billing-database-analysis.md`
- Аудит/статус рефакторинга: `docs/architecture-audit.md`
- Контекст проекта, визуальный рефактор: `docs/agents/agent-handbook.md`

Не грузить доки вне вашей области задачи — это тратит токены без пользы.

## Key make commands
- `make up` / `make down` / `make restart` — containers
- `make tests` — PHPUnit
- `make architecture` — grep-based architecture guard (run before finishing)
- `make prod` — pre-deploy: `architecture + tests + yarn-build`
- `make yarn-watch` — frontend dev (auto-regenerates JS contracts from PHP)
- `make yarn-build` — production frontend build
- `make artisan <cmd>` — artisan via Sail
- `make create-domain NAME=<X>` — scaffold new DDD domain

## Domain structure
- `core/Domains/*` — pure domain, zero Laravel/HTTP deps
- `core/App/*` — Commands with `execute()`, never `Handler`/`handle()`
- `app/*` — transport: thin controllers, Eloquent repos, mappers, DI bindings
- `Mapper` is the only place for repo ↔ domain transformation
- DI bindings: `app/Providers/BindingProvider.php`
- Reference domain: `core/Domains/News/` (copy structure from here)

## Frontend
- 3 Vue apps: `app.js` (public), `admin.js`, `profile.js`
- Composition API + `<script setup>` — never `export default { }`
- `resources/js/api/index.js` is auto-generated — do not edit manually. **Никогда** не писать URL вручную, использовать только сгенерированные беком функции из `@api`.
- Vite uses polling for HMR (Docker requirement)
- `CustomSelect` ждёт `{value, label}`, `EnumCommonTrait::json()` отдаёт `{key, value}` — всегда нормализовать через computed
- Табличная вёрстка (`<table>`) в личном кабинете (profile) **запрещена**. Пользователи в основном с телефонов. Только карточки (BEM-блоки `.profile-*-card`, `.page-card`). Исключение — только вынужденные случаи (например, админка).

## Редактирование файлов (Surgeon Rule)
- `oldString` должен содержать **только целевую строку** (максимум ±1 токен для уникальности).
- `newString` — то же самое, с минимальным изменением. Не добавлять/удалять пустые строки, не менять отступы, не сбивать выравнивание `=`, `->method()`, `catch` и т.д.
- После каждого `edit` — делать `read` изменённого участка и `git diff` чтобы убедиться, что не задето лишнее.
- Если нужно откатить — `git checkout -- filename`, не делать edit поверх edit.

## Before finishing
- `make architecture` — always if runtime code changed
- `make prod` — if backend/frontend runtime code changed
- `php -l` for changed PHP files if syntax error risk