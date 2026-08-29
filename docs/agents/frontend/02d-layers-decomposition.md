### Component decomposition

Компонент должен иметь одну причину для изменения. Для feature-компонентов это обычно один из типов:

- page/block container: загрузка данных, permissions, coordination;
- list/table: отображение коллекции, pagination/sort/filter events;
- item/row/card: отображение одной сущности;
- form/dialog: редактирование и submit flow;
- pure UI primitive: input, select, calendar, uploader, empty/error/loading state.

Жёсткие критерии для нового и активно изменяемого кода:

- целевой размер SFC: до 250 строк;
- компонент больше 320 строк считается architecture debt и не должен расти;
- компонент больше 400 строк перед значимой feature-правкой сначала декомпозируется;
- template больше 120 строк надо делить на child components или slots;
- script больше 180 строк надо делить на composables/API services/helpers;
- style больше 120 строк надо переносить в локальные подкомпоненты или нормальный Sass слой;
- больше 8 props или больше 8 emits требует пересмотра границы компонента;
- child component не должен повторно загружать данные, если parent уже владеет списком/формой;
- один компонент не должен одновременно содержать list, item editor, modal lifecycle, HTTP, permissions, formatting и
  file upload.

При декомпозиции сначала выделять стабильные границы:

- `*Block`/`*Page` остаётся container и orchestrator;
- `*List` получает items/loading/empty и эмитит list actions;
- `*Item`/`*Row` получает одну entity и эмитит действия;
- `*Form` владеет form model/errors/submit;
- `*Dialog` владеет open/close/focus lifecycle;
- повторяемые query/form mechanics выносить в `composables`, а не в mixins.

Для shared form-компонентов обязательный паттерн такой:

- основной SFC оставляет публичный контракт, layout и wiring;
- нормализация options/value/search state выносится в composables;
- dropdown/list/menu rendering выносится в child component, если иначе shared input растёт в монолит;
- keyboard navigation, active item и outside-click lifecycle не размазываются по template, а живут в composable.
- общие визуальные правила shared form primitives должны жить в `resources/sass/form.scss`;
- локальные `style scoped` в form primitives допустимы только для уникального поведения, а не для повторяемых базовых
  стилей;
- если стиль повторяется между primitives, его сначала выносят в Sass-слой, а не дублируют в компонентных `<style>`.

Для больших feature-block'ов обязательный паттерн такой:

- Vue container держит только composition root, template wiring и события страницы;
- navigation/history/breadcrumb state выносится в отдельный composable;
- file/item actions выносятся в отдельный composable, если они живут рядом с навигацией;
- если блок уже содержит списки/формы/side effects, он не должен превращаться в один большой `use*Block` hook.
- прямое обновление DOM, например breadcrumb HTML replacement, должно жить в отдельном adapter/composable, а не в
  navigation/state hook.
- если feature decomposed на несколько child components или composables, держи их в отдельном подкаталоге рядом с
  родительским блоком, а не рядом с несвязанными компонентами того же feature;
- для дочерних частей одна feature tree должна иметь свой локальный каталог, например `user-item/*`, `folder/*`,
  `search-select/*`, чтобы распил оставался сгруппированным и не расползался по соседним папкам.
- для тяжёлых admin CRUD-блоков базовый распил такой: `*Block` остаётся orchestrator, `*List` отвечает за список и list
  actions, `*Editor`/`*Form` отвечает за редактирование одной сущности, а сложные permissions/matrix/panel механики
  выносятся в отдельные child components внутри локального feature каталога;

Существующие большие компоненты фиксируются в `scripts/frontend-architecture-allowlist.txt`. Если allowlist падает из-за
роста строки/нового нарушения, правильное действие - декомпозировать или мигрировать компонент, а не расширять baseline
без причины.
`scripts/frontend-architecture-allowlist.txt` не является архивом старого debt:
- если компонент исправлен, он удаляется из allowlist в том же проходе;
- если allowlist всё ещё содержит компонент, у него должна быть одна актуальная причина;
- перед новым frontend-рефакторингом сначала синхронизируй allowlist с текущим кодом.
Перед каждым новым frontend-рефакторингом сначала сверяй и обновляй чек-лист остатка в
`FRONTEND_STANDARDIZATION_PLAN.md`; без этого новый проход не считается начатым.
Нельзя ухудшать читаемость ради прохождения лимита строк: не удалять осмысленные пустые строки и визуальные разделители
только чтобы уложиться в threshold. Если компонент упёрся в лимит, правильное действие - декомпозиция, а не сжатие
форматирования.
