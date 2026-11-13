<?php declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Services\Queue\DispatchIfNeededTrait;
use Closure;
use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Джоб-зонд для проверки DispatchIfNeededTrait: обработка задаётся тестом.
 */
class LockedProbeJob implements ShouldQueue
{
    use DispatchIfNeededTrait;
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public static ?Closure $onProcess = null;

    public function __construct(
        private readonly int $id,
    )
    {
    }

    protected static function getLockName(): LockNameEnum
    {
        return LockNameEnum::RECALC_CLAIMS_PAID_JOB;
    }

    protected function getIdentificator(): null|int|string
    {
        return $this->id;
    }

    protected function process(): void
    {
        if (self::$onProcess !== null) {
            (self::$onProcess)();
        }
    }
}
