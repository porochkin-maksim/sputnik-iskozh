## 9. Formatting helpers

Не добавлять новые helpers через `app.config.globalProperties`.

Новые форматтеры:

- выносить в pure functions/composables;
- покрывать простыми тестами при сложной логике;
- не смешивать форматирование денег/дат с компонентной разметкой.

Существующие `$formatMoney`, `$formatDate`, `$formatDateTime` можно оставить как legacy compatibility layer.
