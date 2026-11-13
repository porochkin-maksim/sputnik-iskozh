<?php declare(strict_types=1);

namespace App\Listeners\Infra;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;

/**
 * Журнал джобов в канале queue: старт, завершение с длительностью, неудачные попытки и падение.
 *
 * Регистрируется как singleton — время старта хранится между событиями одного джоба.
 */
class LogJobLifecycleListener
{
    private const string CHANNEL = 'queue';

    /** @var array<string, float> */
    private array $startedAt = [];

    /**
     * @return array<class-string, string>
     */
    public function subscribe(): array
    {
        return [
            JobProcessing::class        => 'started',
            JobProcessed::class         => 'finished',
            JobExceptionOccurred::class => 'attemptFailed',
            JobFailed::class            => 'failed',
        ];
    }

    public function started(JobProcessing $event): void
    {
        $this->startedAt[$this->key($event->job)] = microtime(true);

        Log::channel(self::CHANNEL)->info('Джоб запущен', $this->describe($event->job));
    }

    public function finished(JobProcessed $event): void
    {
        // Упавший джоб уже записан в failed() — «выполнен» для него не пишем
        if ($event->job->hasFailed()) {
            return;
        }

        Log::channel(self::CHANNEL)->info('Джоб выполнен', $this->describeFinished($event->job));
    }

    public function attemptFailed(JobExceptionOccurred $event): void
    {
        Log::channel(self::CHANNEL)->warning('Попытка джоба не удалась', [
            ...$this->describe($event->job),
            'duration_ms' => $this->durationMs($event->job),
            'error'       => $event->exception->getMessage(),
        ]);
    }

    public function failed(JobFailed $event): void
    {
        Log::channel(self::CHANNEL)->error('Джоб упал', [
            ...$this->describeFinished($event->job),
            'error' => $event->exception->getMessage(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Job $job): array
    {
        return [
            'job'     => $job->resolveName(),
            'id'      => $job->getJobId(),
            'queue'   => $job->getQueue(),
            'attempt' => $job->attempts(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeFinished(Job $job): array
    {
        $context = [...$this->describe($job), 'duration_ms' => $this->durationMs($job)];

        unset($this->startedAt[$this->key($job)]);

        return $context;
    }

    private function durationMs(Job $job): int
    {
        $startedAt = $this->startedAt[$this->key($job)] ?? null;

        return $startedAt === null ? 0 : (int) round((microtime(true) - $startedAt) * 1000);
    }

    private function key(Job $job): string
    {
        return $job->getJobId() ?: spl_object_hash($job);
    }
}
