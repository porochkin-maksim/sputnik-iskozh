### API layer

Для нового кода HTTP-вызовы оформлять как функции в API/service module, а не прямо в компонентах.

Правила:

- компонент вызывает `api`/`service` функцию;
- API function отвечает за route helper, axios, payload shape;
- component отвечает за UI state и обработку результата;
- ошибки нормализуются в одном месте, чтобы формы показывали одинаковые сообщения.

`resources/js/routes-functions.js` и `resources/js/routes.json` считать generated/route helper слоем. Не вносить ручные
бизнес-правки в generated routes.
- Для backend controllers, которые обслуживают frontend screens, держать явную навигационную подсказку в комментарии
  над action-методом:
  - `// vue: resources/js/components/...`
  - `// blade: resources/views/...`
  - если endpoint связан сразу с несколькими child-компонентами, перечислять main shell и local feature children.
