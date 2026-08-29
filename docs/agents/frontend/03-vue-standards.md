## 3. Vue 3 standards

Для нового Vue-кода использовать SFC и Composition API.

Рекомендуемый стиль:

- `<script setup>` для новых компонентов;
- `defineProps`, `defineEmits`;
- `computed` вместо ручной синхронизации derived state;
- `watch` только для side effects, не для обычных вычислений;
- `onMounted` только для загрузки/инициализации, которую нельзя сделать декларативно;
- `provide/inject` только для локального component tree context, не как service locator.

Options API можно сохранять в существующих компонентах. Не переписывать старый компонент только ради смены стиля, если
задача не требует этого.
