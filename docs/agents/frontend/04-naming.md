## 4. Naming and structure

Компоненты:

- file name: `PascalCase.vue`;
- component name: `PascalCase`;
- Blade/global tag: `kebab-case`;
- event name: `kebab-case`;
- props: camelCase в JS, kebab-case в templates.

Новые директории выбирать по feature/domain, а не по техническому типу:

- хорошо: `components/admin/invoices/*`;
- хуже: `components/forms/*` для всего проекта без domain context.

Повторяемые UI primitives можно держать в common/shared зоне, но только если они действительно переиспользуются.

При переносе компонента, создании proxy/wrapper-обёртки или compatibility shim обязательно:

- сначала проверить `defineProps`/`props` и `defineEmits`/`emits` у целевого компонента;
- явно объявить и прокинуть все обязательные props в обёртке;
- не полагаться на `v-bind="$attrs"` как на единственный механизм сохранения контракта;
- не оставлять фиктивные заглушки вроде пустых строк для required props;
- перед завершением проверить все места использования, где required props могли потеряться после миграции.
