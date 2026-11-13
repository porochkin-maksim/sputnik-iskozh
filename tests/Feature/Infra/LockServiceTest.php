<?php declare(strict_types=1);

namespace Tests\Feature\Infra;

use App\Models\Infra\Lock;
use Carbon\Carbon;
use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Core\Domains\Infra\DbLock\Service\LockService;
use Illuminate\Database\QueryException;
use LogicException;
use RuntimeException;
use Tests\Feature\FeatureTestCase;
use Tests\Support\OtherConnectionLockService;

/**
 * Захват блокировки атомарен: одно имя — один владелец.
 */
class LockServiceTest extends FeatureTestCase
{
    use OtherConnectionLockService;

    private const LockNameEnum NAME = LockNameEnum::RECALC_CLAIMS_PAID_JOB;

    private LockService $lockService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lockService = app(LockService::class);
    }

    public function test_acquire_succeeds_once_until_released(): void
    {
        $this->assertTrue($this->lockService->acquire(self::NAME, 60, 7));
        $this->assertFalse($this->lockService->acquire(self::NAME, 60, 7), 'занятую блокировку нельзя взять повторно');
        $this->assertTrue($this->lockService->isLocked(self::NAME, 7));

        $this->lockService->release(self::NAME, 7);

        $this->assertFalse($this->lockService->isLocked(self::NAME, 7));
        $this->assertTrue($this->lockService->acquire(self::NAME, 60, 7));
    }

    public function test_acquire_is_independent_per_postfix(): void
    {
        $this->assertTrue($this->lockService->acquire(self::NAME, 60, 7));
        $this->assertTrue($this->lockService->acquire(self::NAME, 60, 8));
    }

    public function test_acquire_takes_over_expired_lock(): void
    {
        $this->storeLock(self::NAME->value . '-7', Carbon::now()->subMinute());

        $this->assertTrue($this->lockService->acquire(self::NAME, 60, 7));
        $this->assertTrue($this->lockService->isLocked(self::NAME, 7));
        $this->assertSame(1, Lock::where(Lock::NAME, self::NAME->value . '-7')->count());
    }

    public function test_lock_name_is_unique_in_storage(): void
    {
        $this->storeLock('same-name', Carbon::now()->addHour());

        $this->expectException(QueryException::class);

        $this->storeLock('same-name', Carbon::now()->addHour());
    }

    public function test_exclusive_blocks_other_connection_until_callback_finishes(): void
    {
        $other = $this->lockServiceOnOtherConnection();

        $result = $this->lockService->exclusive(self::NAME, 7, function () use ($other): string {
            try {
                $other->exclusive(self::NAME, 7, static fn(): string => 'вошёл', 0);
                $this->fail('второе соединение не должно войти в занятую секцию');
            }
            catch (RuntimeException $e) {
                $this->assertStringContainsString('Не удалось дождаться', $e->getMessage());
            }

            // другой ключ не блокируется
            $this->assertSame('other-key', $other->exclusive(self::NAME, 8, static fn(): string => 'other-key', 0));

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame('free', $other->exclusive(self::NAME, 7, static fn(): string => 'free', 0));
    }

    public function test_exclusive_frees_lock_when_callback_throws(): void
    {
        try {
            $this->lockService->exclusive(self::NAME, 7, static fn() => throw new LogicException('boom'));
            $this->fail('исключение из обработчика должно дойти до вызывающего');
        }
        catch (LogicException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $other = $this->lockServiceOnOtherConnection();

        $this->assertSame('free', $other->exclusive(self::NAME, 7, static fn(): string => 'free', 0));
    }

    private function storeLock(string $name, Carbon $expireAt): void
    {
        Lock::query()->forceCreate([
            Lock::NAME      => $name,
            Lock::EXPIRE_AT => $expireAt,
        ]);
    }
}
