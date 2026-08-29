# Frontend Architecture Standard — Index

Дополняет backend-правила из `ARCHITECTURE.md`. Стек: Laravel + Vite + Vue 3.
Tooling (yarn/build/watch) запускать только через Docker/Sail (`make yarn ...`), не локальные `npm`/`yarn`/`node`.

Цель: предсказуемый тестируемый Vue-код; не смешивать Blade/jQuery/Bootstrap-runtime и бизнес-сценарии внутри
компонентов; снижать legacy-глобалы без большой переписи.

Документ разбит на срезы — грузите только релевантные задаче, а не весь файл.

| Срез | Когда читать | Файл |
|---|---|---|
| Текущий стек | любая frontend-задача (контекст) | [01-stack.md](agents/frontend/01-stack.md) |
| Слои: Entry points | регистрация компонентов, composition root | [02a-layers-entry.md](agents/frontend/02a-layers-entry.md) |
| Слои: Components | написание/правка Vue-компонента | [02b-layers-components.md](agents/frontend/02b-layers-components.md) |
| Слои: Styles | стили, Sass, UI-примитивы (CustomInput/CustomSelect) | [02c-layers-styles.md](agents/frontend/02c-layers-styles.md) |
| Слои: Component decomposition | декомпозиция больших SFC, лимиты строк | [02d-layers-decomposition.md](agents/frontend/02d-layers-decomposition.md) |
| Слои: API layer | HTTP-вызовы, route helpers | [02e-layers-api.md](agents/frontend/02e-layers-api.md) |
| Слои: CSRF handling | retry при 419 | [02f-layers-csrf.md](agents/frontend/02f-layers-csrf.md) |
| Слои: Generated contracts | `@api`, aliases, генераторы frontend-контрактов | [02g-layers-generated-contracts.md](agents/frontend/02g-layers-generated-contracts.md) |
| Слои: Store | Vuex vs local state | [02h-layers-store.md](agents/frontend/02h-layers-store.md) |
| Vue 3 standards | новый Vue-код, Composition API | [03-vue-standards.md](agents/frontend/03-vue-standards.md) |
| Naming and structure | именование файлов/пропсов, feature-каталоги | [04-naming.md](agents/frontend/04-naming.md) |
| Data flow | поток данных, списки (loading/empty/error) | [05-data-flow.md](agents/frontend/05-data-flow.md) |
| Forms | формы, валидация, submit | [06-forms.md](agents/frontend/06-forms.md) |
| Permissions and access | `usePermissions`, `can*` | [07-permissions.md](agents/frontend/07-permissions.md) |
| Bootstrap, jQuery and DOM | legacy jQuery/Bootstrap в Vue | [08-bootstrap-jquery.md](agents/frontend/08-bootstrap-jquery.md) |
| Formatting helpers | форматтеры, globalProperties | [09-formatting.md](agents/frontend/09-formatting.md) |
| Error handling | конвенция обработки HTTP-ошибок | [10-error-handling.md](agents/frontend/10-error-handling.md) |
| Performance | dynamic import, watchers, keys | [11-performance.md](agents/frontend/11-performance.md) |
| Accessibility and UX | клавиатура, a11y baseline | [12-accessibility.md](agents/frontend/12-accessibility.md) |
| Laravel integration | Blade ↔ Vue границы | [13-laravel-integration.md](agents/frontend/13-laravel-integration.md) |
| Migration rule | рефакторинг legacy frontend | [14-migration-rule.md](agents/frontend/14-migration-rule.md) |
| Frontend checks | `make yarn-build`, grep-guards | [15-checks.md](agents/frontend/15-checks.md) |

План стандартизации и backlog (фазы, P0-P2) — отдельный документ
`FRONTEND_STANDARDIZATION_PLAN.md`; грузить только для задач по стандартизации/рефактору frontend, не для обычной
разработки.
