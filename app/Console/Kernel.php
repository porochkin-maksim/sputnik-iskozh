<?php declare(strict_types=1);

namespace App\Console;

use App\Jobs\Billing\NotifyAboutBillingReconcileFailureJob;
use App\Services\Queue\QueueEnum;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('cache:clear-all')->dailyAt('03:00');
        $schedule->command('schedule:clear-cache')->dailyAt('03:00');

        $schedule->command('billing:reconcile')->dailyAt('04:15')
            ->appendOutputTo($this->scheduleLogPath('billing-reconcile'))
            ->onFailure(static function (): void {
                Log::critical('Расхождения в биллинге, проверьте billing:reconcile');
                NotifyAboutBillingReconcileFailureJob::dispatch();
            });

        $this->scheduleQueues($schedule);
        $this->scheduleLocksCleanup($schedule);
        $this->scheduleResetAutoIncrement($schedule);
    }

    /**
     * Файл вывода задачи планировщика: отдельный на каждый день, в папке logs/schedule
     */
    private function scheduleLogPath(string $task): string
    {
        $directory = storage_path('logs/schedule');

        File::ensureDirectoryExists($directory);

        return sprintf('%s/%s-%s.log', $directory, $task, date('Y-m-d'));
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }

    private function scheduleQueues(Schedule $schedule): void
    {
        $schedule->command('queue:restart')
            ->hourly()
            ->name('queue.restart')
            ->withoutOverlapping()
        ;

        $schedule->command(sprintf('queue:work --queue=%s --stop-when-empty --sleep=3 --tries=3 --timeout=600 --verbose', implode(',', QueueEnum::values())))
            ->everyMinute()
            ->name('queue.work-normal')
            ->withoutOverlapping()
        ;

        // Раз в неделю: файлы логов старше LOG_DAYS во всех папках storage/logs
        $schedule->command('storage:logs:clear-unused-files --force')
            ->weeklyOn(1, '03:00')
            ->name('storage.logs.clear-unused-files')
        ;

        $schedule->command('db:clear-old-data')
            ->monthly()
            ->name('db.clear-old-data')
        ;
    }

    /**
     * Расписание очистки блокировок
     */
    private function scheduleLocksCleanup(Schedule $schedule): void
    {
        // Очистка истекших блокировок каждый час
        $schedule->command('db:clear-locks --expired-only --force')
            ->hourly()
            ->name('locks.clear-expired')
            ->withoutOverlapping()
            ->appendOutputTo($this->scheduleLogPath('locks-cleanup'))
        ;

        // Дополнительно: раз в сутки в 03:30 чистим старые активные блокировки (старше 24 часов)
        $schedule->command('db:clear-locks --older-than=1440 --force')
            ->dailyAt('03:30')
            ->name('locks.clear-stale')
            ->withoutOverlapping()
            ->appendOutputTo($this->scheduleLogPath('locks-cleanup'))
        ;

        $schedule->command('history:sync-primary-ids')
            ->mondays()
            ->name('history.sync-primary-ids')
            ->withoutOverlapping()
            ->appendOutputTo($this->scheduleLogPath('history-sync'))
        ;
    }

    /**
     * Расписание сброса AUTO_INCREMENT для всех таблиц
     */
    private function scheduleResetAutoIncrement(Schedule $schedule): void
    {
        $schedule->command('db:reset-auto-increment --force')
            ->dailyAt('04:00')
            ->name('db.reset-auto-increment')
            ->withoutOverlapping()
            ->appendOutputTo($this->scheduleLogPath('auto-increment-reset'))
        ;
    }
}