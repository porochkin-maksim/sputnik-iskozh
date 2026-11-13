<?php declare(strict_types=1);

namespace Tests\Support\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use LogicException;

/**
 * Простейший джоб для проверки журнала очереди: выполняется либо падает.
 */
class PlainProbeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        private readonly bool $fails = false,
    )
    {
    }

    public function handle(): void
    {
        if ($this->fails) {
            throw new LogicException('джоб сломался');
        }
    }
}
