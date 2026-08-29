### Store

Vuex использовать только для состояния, которое реально разделяется между страницами или несколькими независимыми
ветками компонентов.

Предпочтения:

- локальный `ref/reactive` для состояния одного компонента;
- props/events для parent-child связи;
- composable для повторяемой frontend логики;
- Vuex module для auth/permissions/global dictionaries/cross-page cache.

Не класть в Vuex:

- состояние формы, если оно живёт в одном компоненте;
- временные loading флаги одного запроса;
- копии backend entities без необходимости.
