### CSRF handling

- Если backend отвечает `419` на axios-запрос, frontend должен автоматически обновить CSRF cookie через
  `/sanctum/csrf-cookie` и повторить запрос один раз.
- Повторный retry после неудачного refresh не выполнять: если refresh не помог, ошибку надо вернуть наверх.
- CSRF retry должен жить в одном runtime adapter/interceptor слое, а не в отдельных компонентах или API функциях.
- Для axios runtime в проекте `withCredentials` должен быть включён, чтобы `XSRF-TOKEN` cookie корректно обновлялся.
