### Entry points

Файлы `resources/js/app.js`, `resources/js/admin.js`, `resources/js/profile.js` являются composition root.

В entrypoint можно:

- создать Vue app;
- подключить store/plugins;
- зарегистрировать page/root components;
- прочитать минимальные bootstrap данные из `window`.

В entrypoint нельзя:

- писать бизнес-логику;
- делать HTTP-запросы;
- хранить форматирование и domain-specific helper logic;
- раздувать список глобальных регистраций без необходимости.

Если entrypoint растёт, регистрацию компонентов надо выносить в локальные registration modules рядом с entrypoint.

Каждый архитектурный рефакторинг должен завершаться фиксацией найденного правила или паттерна в
`FRONTEND_ARCHITECTURE.md` или `FRONTEND_STANDARDIZATION_PLAN.md`.
Если после изменения появился новый устойчивый стандарт, его нельзя оставлять только в коде или в переписке.
После миграции компонента сразу удаляй неиспользуемые imports; dead imports в `script setup` и Options API файлах
считаются архитектурным мусором.
