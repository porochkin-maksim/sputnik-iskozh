### Generated frontend contracts

Backend может синхронизировать данные для frontend, чтобы не дублировать route names, enums и request keys вручную.

Текущие генераторы:

- `front:export-route-list-command` пишет `resources/js/routes.json`;
- `front:export-route-functions-list-command` пишет `resources/js/api/index.js`;
- `front:export-enum` пишет `resources/js/utils/enum.js`;
- `front:export-request-arguments-command` должен писать `resources/js/utils/request-arguments.js`, но сейчас команда
  фактически отключена ранним `return`.

Правила для generated файлов:

- generated файл должен начинаться с явного комментария `AUTO-GENERATED` / `Не редактировать вручную`;
- generated файл не должен содержать дату генерации, если это создаёт шум в diff;
- ручные правки в generated файлах запрещены;
- новый frontend код должен импортировать API из `@api`, а не из legacy `routes-functions.js`;
- shared/cross-cutting imports are mandatory through project aliases:
    - `@common` for shared UI primitives, wrappers and common shared widgets;
    - `@api` for generated API functions;
    - `@composables` for reusable composables;
    - `@utils` for utilities/helpers;
    - `@form` for shared form primitives;
    - `@components` for shared domain UI blocks that are intentionally cross-cutting.
- access modifiers must be expressed as named `can*` booleans derived from `usePermissions().has(section, action)`;
- do not use generic `actions.edit/view/drop` as a permission gate when the intent is access control;
- `PermissionEnum` section/action keys are canonical for frontend access checks;
- if the imported component lives lower in the same feature tree as the parent, import it with a relative path instead
  of an alias;
- do not use deep relative paths like `../../../...` for shared/cross-cutting modules if the same module is available
  through an alias;
- do not mix alias and relative paths for the same import category inside one file: shared layers must stay on aliases,
  same-tree feature children must stay relative;
- keep alias usage stable and predictable:
    - shared UI via `@common`;
    - forms via `@form`;
    - composables via `@composables`;
    - utilities via `@utils`;
    - API via `@api`;
    - shared domain widgets via `@components`;
- `routes-functions.js` считать legacy generated layer и постепенно выводить из использования;
- `routes.json` использовать только для metadata/navigation, не как основной HTTP client;
- PHP генератор должен экранировать JS/JSON значения через безопасные serializers, а не конкатенацией строк;
- генерация должна быть идемпотентной: повторный запуск без backend изменений не меняет diff;
- генераторы должны запускаться перед frontend build, если менялись routes/enums/request contracts;
- канонический build command: `make yarn-build`, потому что он запускает генераторы и затем `yarn run build` внутри
  Sail.

Правила naming для generated API:

- function names: `Api{RouteNameInPascalCase}`;
- route args идут первыми и обязательны;
- `getParams = {}` перед `postData = null`;
- upload payload проходит через `prepareRequestData`;
- компонентам запрещено собирать URI вручную, если route есть в generated API.
