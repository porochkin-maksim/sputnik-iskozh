<?php declare(strict_types=1);

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\NullHandler;

/*
|--------------------------------------------------------------------------
| Логи разделены по типам: каждый канал пишет в свою папку storage/logs/<тип>/
| отдельным файлом на день. Срок хранения един для всех — LOG_DAYS.
|
| Файлы, которые пишет не Monolog (вывод планировщика и воркеров),
| удаляет команда storage:logs:clear-unused-files.
|--------------------------------------------------------------------------
*/

$days = (int) env('LOG_DAYS', 7);

$daily = static fn(string $type, array $extra = []): array => [
    'driver'               => 'daily',
    'path'                 => storage_path("logs/{$type}/{$type}.log"),
    'level'                => env('LOG_LEVEL', 'debug'),
    'days'                 => $days,
    'replace_placeholders' => true,
    ...$extra,
];

return [
    'default' => env('LOG_CHANNEL', 'stack'),

    // Сколько дней хранить файлы логов
    'days' => $days,

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace'   => false,
    ],

    'channels' => [
        // Имя оставлено ради LOG_CHANNEL=stack в существующих .env
        'stack' => [
            'driver'            => 'stack',
            'channels'          => ['app'],
            'ignore_exceptions' => false,
        ],

        // Общие записи приложения
        'app' => $daily('app'),

        // Необработанные исключения, одна JSON-строка на запись
        'errors' => $daily('errors', [
            'level'     => 'error',
            'formatter' => JsonFormatter::class,
        ]),

        // Журнал джобов: старт, завершение, падение
        'queue' => $daily('queue'),

        // Запросы к внешним системам (1С OData, ВТБ)
        'integrations' => $daily('integrations'),

        'translations' => [
            'driver'               => 'single',
            'path'                 => storage_path('logs/translations.log'),
            'level'                => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        'null' => [
            'driver'  => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/app/emergency.log'),
        ],
    ],
];
