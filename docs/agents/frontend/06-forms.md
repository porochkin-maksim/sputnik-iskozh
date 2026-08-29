## 6. Forms

Формы должны быть предсказуемыми:

- отдельная model object/ref для form state;
- отдельный errors object;
- единая обработка validation errors с backend;
- submit button блокируется во время отправки;
- optimistic UI использовать только там, где откат очевиден;
- destructive actions требуют confirmation UI.

Frontend validation допускается только как UX-подсказка. Источник истины по бизнес-валидации остаётся backend
command/validator.
