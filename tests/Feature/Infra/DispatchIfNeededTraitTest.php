<?php declare(strict_types=1);

namespace Tests\Feature\Infra;

use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Illuminate\Support\Facades\Queue;
use LogicException;
use RuntimeException;
use Tests\Feature\FeatureTestCase;
use Tests\Support\Jobs\LockedProbeJob;
use Tests\Support\OtherConnectionLockService;

/**
 * Блокировка очереди отвечает только на вопрос «задача уже ждёт запуска»,
 * а взаимное исключение на время обработки — отдельный механизм.
 */
class DispatchIfNeededTraitTest extends FeatureTestCase
{
    use OtherConnectionLockService;

    private const int ID = 5;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        LockedProbeJob::$onProcess = null;
    }

    protected function tearDown(): void
    {
        LockedProbeJob::$onProcess = null;

        parent::tearDown();
    }

    public function test_second_dispatch_is_skipped_while_job_waits_in_queue(): void
    {
        $this->assertTrue(LockedProbeJob::dispatchIfNeeded(self::ID));
        $this->assertFalse(LockedProbeJob::dispatchIfNeeded(self::ID));
        $this->assertTrue(LockedProbeJob::dispatchIfNeeded(self::ID + 1), 'другой ключ не блокируется');

        Queue::assertPushed(LockedProbeJob::class, 2);
    }

    public function test_dispatch_during_processing_queues_new_run(): void
    {
        LockedProbeJob::dispatchIfNeeded(self::ID);

        $queuedDuringProcessing = null;
        LockedProbeJob::$onProcess = static function () use (&$queuedDuringProcessing): void {
            $queuedDuringProcessing = LockedProbeJob::dispatchIfNeeded(self::ID);
        };

        new LockedProbeJob(self::ID)->handle();

        $this->assertTrue($queuedDuringProcessing, 'событие во время обработки не должно теряться');
        Queue::assertPushed(LockedProbeJob::class, 2);
    }

    public function test_processing_excludes_other_worker_for_same_key(): void
    {
        $other = $this->lockServiceOnOtherConnection();

        $otherWorkerEntered = null;
        LockedProbeJob::$onProcess = static function () use ($other, &$otherWorkerEntered): void {
            try {
                $other->exclusive(LockNameEnum::RECALC_CLAIMS_PAID_JOB, self::ID, static fn(): bool => true, 0);
                $otherWorkerEntered = true;
            }
            catch (RuntimeException) {
                $otherWorkerEntered = false;
            }
        };

        new LockedProbeJob(self::ID)->handle();

        $this->assertFalse($otherWorkerEntered, 'второй воркер не должен обрабатывать тот же ключ одновременно');
        $this->assertTrue($other->exclusive(LockNameEnum::RECALC_CLAIMS_PAID_JOB, self::ID, static fn(): bool => true, 0));
    }

    public function test_failed_processing_leaves_nothing_locked(): void
    {
        LockedProbeJob::dispatchIfNeeded(self::ID);
        LockedProbeJob::$onProcess = static fn() => throw new LogicException('boom');

        try {
            new LockedProbeJob(self::ID)->handle();
            $this->fail('ошибка обработки должна дойти до очереди, чтобы та повторила джоб');
        }
        catch (LogicException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $other = $this->lockServiceOnOtherConnection();

        $this->assertTrue($other->exclusive(LockNameEnum::RECALC_CLAIMS_PAID_JOB, self::ID, static fn(): bool => true, 0));
        $this->assertTrue(LockedProbeJob::dispatchIfNeeded(self::ID));
    }

    public function test_sync_dispatch_runs_even_when_job_waits_in_queue(): void
    {
        LockedProbeJob::dispatchIfNeeded(self::ID);

        $processed = 0;
        LockedProbeJob::$onProcess = static function () use (&$processed): void {
            $processed++;
        };

        $this->assertTrue(LockedProbeJob::dispatchSyncIfNeeded(self::ID));
        $this->assertSame(1, $processed, 'синхронный запуск нельзя молча пропускать');
        $this->assertFalse(LockedProbeJob::dispatchIfNeeded(self::ID), 'ожидающий в очереди джоб остаётся единственным');
    }
}
