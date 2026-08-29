## 15. Frontend checks

Минимальный набор проверок, который стоит добавить:

- `make yarn-build`;
- `bash scripts/check-architecture.sh`;
- `make artisan front:export-route-list-command`;
- `make artisan front:export-route-functions-list-command`;
- `make artisan front:export-enum`;
- eslint для `resources/js`;
- prettier или единый formatter для Vue/JS;
- архитектурный grep guard на новые `window.axios` в `.vue`;
- архитектурный grep guard на новые `$(...)`/`jQuery` в `.vue`;
- architecture guard на ручное использование `routes-functions.js` в новом коде;
- architecture guard на Vue components больше 320 строк;
- architecture guard на новый Options API в компонентах;
- smoke build в CI вместе с `make architecture`.

Текущий `scripts/check-architecture.sh` уже проверяет frontend baseline:

- новые direct `window.axios`/`axios.*` в `resources/js/components`;
- новые legacy route helpers `Url.Routes`/`Url.Generator`/`routes-functions` в компонентах;
- jQuery внутри Vue components;
- новый `export default` в Vue components;
- Vue components больше 320 строк.

`scripts/frontend-architecture-allowlist.txt` не является разрешением на дальнейший рост legacy. Это список известных
нарушений, который надо сокращать при миграциях.

Перед завершением frontend-задач обязательно запускать `make yarn-build`, если Docker/Sail окружение доступно. Локальный
`npm run build` не использовать как замену.
