<?php declare(strict_types=1);

namespace Core\Domains\Infra\DbLock\Service;

use App\Models\Infra\Lock;
use Carbon\Carbon;
use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Core\Contracts\DbServiceInterface;
use RuntimeException;

class LockService
{
    public function __construct(
        private readonly DbServiceInterface $dbService,
    )
    {
    }

    /**
     * Проверяет, заблокировано ли имя (активная блокировка существует)
     */
    public function isLocked(LockNameEnum $lockName, string|int|null $postfix = null): bool
    {
        return Lock::where(Lock::NAME, $this->makeName($lockName, $postfix))
            ->where(Lock::EXPIRE_AT, '>', Carbon::now())
            ->exists()
        ;
    }

    /**
     * Атомарно захватывает блокировку: проверка и захват — одно действие,
     * единственность владельца гарантирует уникальный индекс по имени.
     *
     * @return bool false, если блокировка уже занята
     */
    public function acquire(LockNameEnum $lockName, int $minutes = 60, string|int|null $postfix = null): bool
    {
        $name     = $this->makeName($lockName, $postfix);
        $now      = Carbon::now();
        $expireAt = $now->copy()->addMinutes($minutes);

        $inserted = Lock::query()->insertOrIgnore([
            Lock::NAME       => $name,
            Lock::EXPIRE_AT  => $expireAt,
            Lock::CREATED_AT => $now,
            Lock::UPDATED_AT => $now,
        ]);

        if ($inserted > 0) {
            return true;
        }

        // Имя занято: перехватить можно только истёкшую блокировку
        return Lock::where(Lock::NAME, $name)
            ->where(Lock::EXPIRE_AT, '<=', $now)
            ->update([Lock::EXPIRE_AT => $expireAt]) > 0
        ;
    }

    /**
     * Выполняет обработчик под взаимным исключением по имени.
     * Блокировка принадлежит соединению с БД: если процесс умер, она снимается сама.
     *
     * @throws RuntimeException Если блокировку не удалось дождаться
     */
    public function exclusive(
        LockNameEnum    $lockName,
        string|int|null $postfix,
        callable        $callback,
        int             $waitSeconds = 30,
    ): mixed
    {
        $name = $this->makeName($lockName, $postfix);

        // Имена GET_LOCK общие на весь сервер и не длиннее 64 символов
        $rows = $this->dbService->select(
            "SELECT GET_LOCK(SHA1(CONCAT(DATABASE(), ':', ?)), ?) AS acquired",
            [$name, $waitSeconds],
        );

        if ((int) ($rows[0]->acquired ?? 0) !== 1) {
            throw new RuntimeException("Не удалось дождаться блокировки '{$name}'.");
        }

        try {
            return $callback();
        }
        finally {
            $this->dbService->select("SELECT RELEASE_LOCK(SHA1(CONCAT(DATABASE(), ':', ?)))", [$name]);
        }
    }

    /**
     * Освобождает блокировку (удаляет все записи с данным именем).
     */
    public function release(LockNameEnum $lockName, string|int|null $postfix = null): void
    {
        Lock::where(Lock::NAME, $this->makeName($lockName, $postfix))->delete();
    }

    /**
     * Продлевает время жизни блокировки
     */
    public function extend(LockNameEnum $lockName, int $additionalMinutes = 60, string|int|null $postfix = null): bool
    {
        $name = $this->makeName($lockName, $postfix);

        return (bool) Lock::where(Lock::NAME, $name)
            ->where(Lock::EXPIRE_AT, '>', Carbon::now())
            ->update([
                Lock::EXPIRE_AT => $this->dbService->raw("DATE_ADD(" . Lock::EXPIRE_AT . ", INTERVAL {$additionalMinutes} MINUTE)"),
            ])
        ;
    }

    /**
     * Возвращает оставшееся время блокировки в секундах
     */
    public function getRemainingTime(LockNameEnum $lockName, string|int|null $postfix = null): ?int
    {
        $lock = Lock::where(Lock::NAME, $this->makeName($lockName, $postfix))
            ->where(Lock::EXPIRE_AT, '>', Carbon::now())
            ->first()
        ;

        return $lock ? (int) Carbon::now()->diffInSeconds($lock->expire_at) : null;
    }

    private function makeName(LockNameEnum $lockName, string|int|null $postfix = null): string
    {
        return $postfix !== null
            ? $lockName->value . '-' . $postfix
            : $lockName->value;
    }
}
