### Styles

Глобальные и повторяемые стили shared primitives должны жить в Sass-слоях `resources/sass/*.scss`, а не в scattered
component `<style>` blocks.

Правила:

- если стиль повторяется между несколькими components, он сначала выносится в `resources/sass/form.scss` или
  `resources/sass/components/*.scss`;
- повторяемые admin/page/block styles тоже относятся к Sass-слою: `resources/sass/components/*.scss` является основным
  местом для shared UI styling;
- если для form control уже существует shared primitive в `resources/js/components/common/form/`, raw HTML control в Vue
  component заменяется на primitive; исключения допустимы только для hidden/file/editor surfaces и должны быть явными;
- для compact toolbar/search inputs использовать `InlineInput`; для обычных form/dialog flows использовать
  `CustomInput`;
- `SimpleSelect` допустим для compact/select-only flows; `CustomSelect` использовать, когда нужен label/wrapper/errors
  контракт;
- `hidden`, `file` и editor surfaces считаются отдельными исключениями и не должны превращаться в псевдо-primitive
  только ради единообразия;
- локальный `<style scoped>` в Vue component допустим только для уникального layout/animation/behavior, который не имеет
  смысла тащить в глобальный Sass;
- пустые `<style scoped>` блоки запрещены;
- если style block изменяется ради одного shared primitive, сначала проверить, нельзя ли это выразить общим Sass
  selector-ом на уровне feature tree;
- общие primitives должны ссылаться на один источник визуального правила, а не дублировать одинаковые значения в
  нескольких файлах.
- если repeated layout/styling lives inside one feature block, prefer a dedicated Sass partial over a component-scoped
  style block.
- для повторяющихся auth/public form shell patterns использовать blade components или partials вместо копипасты
  container/row/card scaffolding;
- shared overlay/notification/loading patterns должны жить в Sass-слое, а не в component-scoped styles, если это не
  уникальная анимация или behavior;
- если в Vue component остаётся scoped style, он должен объясняться уникальным local behavior, а не тем, что стиль
  просто не вынесли в Sass.
