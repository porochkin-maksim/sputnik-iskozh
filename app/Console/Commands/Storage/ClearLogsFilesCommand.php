<?php declare(strict_types=1);

namespace App\Console\Commands\Storage;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Удаляет устаревшие файлы логов во всех папках storage/logs.
 *
 * Каналы Monolog чистят свои файлы сами при ротации; команда нужна для того,
 * что пишется мимо них: вывод планировщика, воркеров и файлы старой схемы.
 */
class ClearLogsFilesCommand extends Command
{
    protected $signature = 'storage:logs:clear-unused-files
                            {--days= : Удалять файлы старше указанного количества дней (по умолчанию LOG_DAYS)}
                            {--path= : Директория относительно storage/logs или полный путь (по умолчанию весь storage/logs)}
                            {--dry-run : Только показать, что будет удалено, без реального удаления}
                            {--force : Выполнить удаление без подтверждения}';

    protected $description = 'Удаляет устаревшие файлы логов из storage/logs, включая вложенные папки';

    public function handle(): int
    {
        $days      = (int) ($this->option('days') ?? config('logging.days'));
        $directory = $this->resolveDirectory((string) $this->option('path'));

        if ( ! is_dir($directory)) {
            $this->error("Директория не существует: {$directory}");

            return self::FAILURE;
        }

        $outdated = $this->findOutdatedLogs($directory, Carbon::now()->subDays($days));

        if ($outdated === []) {
            $this->info("Нет файлов логов старше {$days} дней в {$directory}");

            return self::SUCCESS;
        }

        $this->info('Найдено файлов для удаления: ' . count($outdated));

        if ($this->option('dry-run')) {
            foreach ($outdated as $file) {
                $this->line("  - {$file->getRelativePathname()}");
            }
            $this->warn('DRY-RUN: Никакие файлы не были удалены.');

            return self::SUCCESS;
        }

        if ( ! $this->option('force') && ! $this->confirm('Удалить ' . count($outdated) . ' файлов?')) {
            $this->info('Операция отменена.');

            return self::SUCCESS;
        }

        $deleted = 0;
        foreach ($outdated as $file) {
            if (File::delete($file->getPathname())) {
                $deleted++;
                $this->line("Удалён: {$file->getRelativePathname()}");
            }
            else {
                $this->error("Не удалось удалить: {$file->getRelativePathname()}");
            }
        }

        $this->info("Удалено файлов: {$deleted}");

        return self::SUCCESS;
    }

    private function resolveDirectory(string $path): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || str_contains($path, ':')) {
            return $path;
        }

        return rtrim(storage_path('logs/' . $path), DIRECTORY_SEPARATOR);
    }

    /**
     * @return SplFileInfo[]
     */
    private function findOutdatedLogs(string $directory, Carbon $threshold): array
    {
        return array_values(array_filter(
            File::allFiles($directory),
            static fn(SplFileInfo $file): bool => $file->getExtension() === 'log'
                && $file->getMTime() < $threshold->getTimestamp(),
        ));
    }
}
