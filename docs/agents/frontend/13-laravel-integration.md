## 13. Laravel integration

Blade отвечает за:

- layout;
- mount points;
- server-provided bootstrap data;
- initial page shell.

Blade не должен:

- собирать сложное Vue state дерево;
- дублировать frontend business logic;
- напрямую вмешиваться в Vue-controlled DOM после mount.

Vue не должен:

- знать имена backend classes;
- зависеть от Eloquent field constants;
- строить URLs вручную, если есть route helper слой.

При изменении Laravel routes/enums/request argument contracts backend-разработчик обязан обновить generated frontend
artifacts и проверить frontend build.
