<?php declare(strict_types=1);

namespace Core\Contracts;

/**
 * Один писатель на лицевой счёт: всё, что меняет списания счёта, выполняется через этот замок.
 */
interface AccountLockInterface
{
    /**
     * Выполняет действие в транзакции БД с блокировкой строки лицевого счёта.
     * При исключении транзакция откатывается.
     */
    public function exclusive(int $accountId, callable $callback): mixed;
}
