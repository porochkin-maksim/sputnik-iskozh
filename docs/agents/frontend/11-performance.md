## 11. Performance

Новый код должен:

- не грузить heavy editors/charts там, где они не нужны;
- использовать dynamic import для тяжёлых page-only компонентов;
- избегать deep watchers на больших коллекциях;
- использовать stable keys в `v-for`;
- не хранить большие response copies в нескольких местах.

Редакторы TinyMCE/TipTap/Quill и Chart.js подключать локально в компоненте/feature, если это возможно без большого
рефакторинга entrypoint.
