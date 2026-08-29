## 5. Data flow

Направление данных:

- backend отдаёт primitives/resources;
- entrypoint передаёт начальные данные в root component;
- component загружает данные через API service;
- child получает данные через props;
- child сообщает об изменениях через emits;
- сохранение проходит через API service и backend command.

Для списков обязательно предусматривать:

- loading state;
- empty state;
- error state;
- pagination/sort/filter state;
- защиту от двойной отправки destructive actions.
