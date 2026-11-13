<?php declare(strict_types=1);

namespace App\Services\Logs;

use Illuminate\Support\Facades\File;
use SplFileInfo;
use stdClass;

/**
 * Доступ к файлам логов в storage/logs для админки.
 *
 * Единственное место, где тип и имя файла из запроса превращаются в путь:
 * наружу отдаются только *.log из известных папок.
 */
class LogFileStorage
{
    /** Файлы, лежащие прямо в storage/logs (старая схема и прочее) */
    public const string TYPE_OTHER = 'other';

    private const string FILE_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*\.log$/';

    private const array TYPE_TITLES = [
        'app'            => 'Приложение',
        'errors'         => 'Ошибки',
        'queue'          => 'Очередь',
        'schedule'       => 'Планировщик',
        'integrations'   => 'Интеграции',
        self::TYPE_OTHER => 'Прочее',
    ];

    /**
     * @return array<string, LogFile[]> тип => файлы, свежие первыми; пустые типы не возвращаются
     */
    public function filesByType(): array
    {
        $result = [];

        foreach ($this->types() as $type) {
            $files = $this->files($type);

            if ($files !== []) {
                $result[$type] = $files;
            }
        }

        return $result;
    }

    public function title(string $type): string
    {
        return self::TYPE_TITLES[$type] ?? $type;
    }

    public function find(string $type, string $name): ?LogFile
    {
        if ( ! in_array($type, $this->types(), true) || preg_match(self::FILE_NAME_PATTERN, $name) !== 1) {
            return null;
        }

        $path = $this->directory($type) . DIRECTORY_SEPARATOR . $name;

        return is_file($path) ? $this->makeFile($type, new SplFileInfo($path)) : null;
    }

    /**
     * Записи файла в формате «одна JSON-строка на запись» (канал errors).
     *
     * @return array<int, stdClass>|null номер строки => запись; null, если файл не в этом формате
     */
    public function jsonEntries(LogFile $file): ?array
    {
        $entries = [];

        foreach (explode("\n", File::get($file->path)) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $entry = json_decode($line);

            if ( ! $entry instanceof stdClass || ! isset($entry->message, $entry->datetime)) {
                return null;
            }

            $entries[] = $entry;
        }

        return $entries === [] ? null : $entries;
    }

    /**
     * Конец файла: большие логи целиком в браузер не отдаются.
     */
    public function tail(LogFile $file, int $maxBytes = 200_000): string
    {
        if ($file->size <= $maxBytes) {
            return File::get($file->path);
        }

        $handle = fopen($file->path, 'rb');
        fseek($handle, -$maxBytes, SEEK_END);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        // Первая строка, скорее всего, обрезана посередине — отбрасываем её
        $firstLineEnd = strpos($content, "\n");

        return mb_scrub($firstLineEnd === false ? $content : substr($content, $firstLineEnd + 1));
    }

    public function delete(LogFile $file): void
    {
        File::delete($file->path);
    }

    /**
     * @return int сколько файлов удалено
     */
    public function deleteAll(string $type): int
    {
        $files = in_array($type, $this->types(), true) ? $this->files($type) : [];

        foreach ($files as $file) {
            $this->delete($file);
        }

        return count($files);
    }

    public function hasType(string $type): bool
    {
        return in_array($type, $this->types(), true);
    }

    /**
     * @return string[] папки внутри storage/logs и тип «прочее» для файлов в корне
     */
    private function types(): array
    {
        $root = storage_path('logs');

        if ( ! is_dir($root)) {
            return [];
        }

        $types = array_map(static fn(string $path): string => basename($path), File::directories($root));

        // Известные типы — в порядке TYPE_TITLES, остальные папки — по алфавиту, «прочее» в конце
        $known   = array_values(array_intersect(array_keys(self::TYPE_TITLES), $types));
        $unknown = array_values(array_diff($types, $known, [self::TYPE_OTHER]));
        sort($unknown);

        return [...$known, ...$unknown, self::TYPE_OTHER];
    }

    /**
     * @return LogFile[]
     */
    private function files(string $type): array
    {
        $directory = $this->directory($type);

        if ( ! is_dir($directory)) {
            return [];
        }

        $files = [];
        foreach (File::files($directory) as $info) {
            if (preg_match(self::FILE_NAME_PATTERN, $info->getFilename()) === 1) {
                $files[] = $this->makeFile($type, $info);
            }
        }

        usort($files, static fn(LogFile $a, LogFile $b): int => [$b->modifiedAt, $b->name] <=> [$a->modifiedAt, $a->name]);

        return $files;
    }

    private function directory(string $type): string
    {
        return $type === self::TYPE_OTHER
            ? storage_path('logs')
            : storage_path('logs' . DIRECTORY_SEPARATOR . $type);
    }

    private function makeFile(string $type, SplFileInfo $info): LogFile
    {
        return new LogFile($type, $info->getFilename(), $info->getPathname(), $info->getSize(), $info->getMTime());
    }
}
