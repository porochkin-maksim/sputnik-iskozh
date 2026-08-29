## 10. Error handling

Для HTTP ошибок нужен единый frontend convention:

- `422` показывает validation errors у формы;
- `403` показывает access denied message или redirect по текущему UX;
- `404` показывает not found state;
- `5xx` показывает общий recoverable error.

Компоненты не должны разбирать разные backend error shapes каждый по-своему.
