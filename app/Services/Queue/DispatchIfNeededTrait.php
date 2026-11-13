<?php declare(strict_types=1);

namespace App\Services\Queue;

use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Core\Domains\Infra\DbLock\Service\LockService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

trait DispatchIfNeededTrait
{
    protected const int TTL = 60;

    abstract protected static function getLockName(): LockNameEnum;

    abstract protected function getIdentificator(): null|int|string;

    protected static function ttl(): int
    {
        return self::TTL;
    }

    /**
     * Ставит задачу в очередь, если такая же (по идентификатору) ещё не ждёт запуска.
     *
     * Блокировка очереди живёт от диспатча до начала обработки: событие,
     * пришедшее во время обработки, поставит новый запуск и не потеряется.
     */
    public static function dispatchIfNeeded(mixed ...$args): bool
    {
        $job = new self(...$args);

        if ( ! app(LockService::class)->acquire(self::getLockName(), self::ttl(), $job->getIdentificator())) {
            return false;
        }

        dispatch($job);

        return true;
    }

    /**
     * Выполняет задачу сейчас же. Ожидающий в очереди джоб этому не мешает:
     * одновременную обработку одного идентификатора исключает {@see self::runExclusive()}.
     */
    public static function dispatchSyncIfNeeded(mixed ...$args): bool
    {
        new self(...$args)->runExclusive();

        return true;
    }

    public function handle(): void
    {
        // Снимаем до обработки: с этого момента новые события ставят новый запуск
        app(LockService::class)->release(self::getLockName(), $this->getIdentificator());

        $this->runExclusive();
    }

    /**
     * Обработка в транзакции под взаимным исключением по идентификатору.
     */
    private function runExclusive(): void
    {
        app(LockService::class)->exclusive(
            self::getLockName(),
            $this->getIdentificator(),
            fn() => DB::transaction(fn() => $this->callProcess()),
        );
    }

    private function callProcess(): mixed
    {
        $method = new ReflectionMethod($this, 'process');
        $arguments = [];

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ( ! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                throw new RuntimeException(sprintf(
                    'Job process dependency "%s" in %s must be a resolvable class type.',
                    $parameter->getName(),
                    static::class,
                ));
            }

            $arguments[] = app($type->getName());
        }

        return $this->process(...$arguments);
    }
}
