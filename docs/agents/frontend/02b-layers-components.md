### Components

Vue components отвечают за UI, user interaction и локальную orchestration.

Компонент может:

- отображать данные;
- управлять локальным UI state;
- вызывать frontend API service/composable;
- эмитить события родителю;
- показывать loading/error/empty states.

Компонент не должен:

- знать Laravel route strings напрямую;
- обращаться к `window.axios` напрямую в новом коде;
- содержать backend business rules;
- использовать jQuery для DOM внутри Vue-controlled subtree;
- использовать jQuery даже для точечного обновления DOM, если это можно сделать через refs или `document.querySelector`;
- мутировать props;
- читать/писать глобальные `window.*`, кроме явно разрешённых bootstrap inputs на границе entrypoint.
