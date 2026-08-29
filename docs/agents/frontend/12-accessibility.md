## 12. Accessibility and UX baseline

Каждый interactive element должен быть доступен с клавиатуры.

Минимум:

- buttons для actions, links для navigation;
- если элемент ведёт на отдельную страницу, он должен быть `<a href>`, чтобы левый клик работал в текущем контексте, а ПКМ/СКМ сохраняли стандартное поведение браузера;
- label для input/select/textarea;
- понятный focus state;
- disabled/loading states не должны ломать layout;
- modal/dropdown lifecycle должен возвращать focus;
- icon-only buttons должны иметь `aria-label`.
