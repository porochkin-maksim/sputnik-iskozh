## 14. Migration rule

При работе с legacy frontend кодом приоритет такой:

1. не ухудшать существующие entrypoints;
2. вынести HTTP из компонента в API service;
3. убрать прямой доступ к `window` из компонента;
4. заменить jQuery DOM manipulation внутри Vue subtree;
5. выделить повторяемую логику в composable;
6. добавить loading/error/empty states;
7. только потом менять Options API на Composition API, если это снижает сложность.

Если изменяемый компонент уже больше 320 строк, feature-правка должна включать хотя бы одно уменьшение сложности: вынос
child component, API service, composable или form/list helper. Если это невозможно в текущей задаче, причина фиксируется
в плане миграции.
