## 8. Bootstrap, jQuery and DOM

Bootstrap JS и legacy jQuery допустимы только вне Vue-controlled DOM или в adapter/composable.

Запрещено в новом Vue-коде:

- искать элементы через `$()` внутри компонента;
- вручную менять DOM, которым управляет Vue;
- создавать Bootstrap instances без cleanup при unmount.

Для Bootstrap widgets в Vue:

- использовать declarative wrapper component или composable;
- делать cleanup в `onBeforeUnmount`;
- не полагаться на глобальный `DOMContentLoaded` для динамически созданной Vue-разметки.
