#!/bin/bash

# Запуск cron для выполнения запланированных задач
# echo "* * * * * root php /var/www/html/artisan schedule:run >> /var/www/html/storage/logs/cron.log 2>&1" | crontab -

#!/bin/bash

# Очистка кэша планировщика
php artisan schedule:clear-cache

# Создание директории для логов, если её нет
LOG_DIR=/var/www/html/storage/logs/schedule
mkdir -p "$LOG_DIR"

# Запуск планировщика в бесконечном цикле
while [ true ]
do
    # Отдельный файл на каждый день; устаревшие удаляет storage:logs:clear-unused-files
    php artisan schedule:run >> "$LOG_DIR/run-$(date +%F).log" 2>&1
    sleep 60
done
