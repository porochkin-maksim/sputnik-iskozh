<?php declare(strict_types=1);

namespace Tests\Support;

use Core\Contracts\DbServiceInterface;
use Core\Domains\Infra\DbLock\Service\LockService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * LockService на отдельном соединении с БД — так выглядит второй воркер.
 */
trait OtherConnectionLockService
{
    private function lockServiceOnOtherConnection(): LockService
    {
        config(['database.connections.second_worker' => config('database.connections.' . DB::getDefaultConnection())]);

        $connection = DB::connection('second_worker');

        return new LockService(new class($connection) implements DbServiceInterface {
            public function __construct(private readonly ConnectionInterface $connection)
            {
            }

            public function transaction(callable $callback): mixed
            {
                return $this->connection->transaction($callback);
            }

            public function beginTransaction(): void
            {
                $this->connection->beginTransaction();
            }

            public function commit(): void
            {
                $this->connection->commit();
            }

            public function rollBack(): void
            {
                $this->connection->rollBack();
            }

            public function raw(string $query): mixed
            {
                return $this->connection->raw($query);
            }

            public function select(string $query, array $bindings = []): array
            {
                return $this->connection->select($query, $bindings);
            }
        });
    }
}
