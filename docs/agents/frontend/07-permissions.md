## 7. Permissions and access

`window.userPermissions` допускается только как bootstrap input в entrypoint.

Новый код должен читать permissions через store/composable, а не напрямую из `window`.

UI может скрывать недоступные действия, но backend permission check остаётся обязательным.
