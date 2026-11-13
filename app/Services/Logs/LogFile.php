<?php declare(strict_types=1);

namespace App\Services\Logs;

/**
 * Файл лога: тип — это папка внутри storage/logs.
 */
readonly class LogFile
{
    public function __construct(
        public string $type,
        public string $name,
        public string $path,
        public int    $size,
        public int    $modifiedAt,
    )
    {
    }
}
