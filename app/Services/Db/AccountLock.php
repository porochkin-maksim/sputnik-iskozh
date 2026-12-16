<?php declare(strict_types=1);

namespace App\Services\Db;

use App\Models\Account\Account;
use App\Repositories\Shared\Cache\CacheLocator;
use Core\Contracts\AccountLockInterface;
use Illuminate\Database\DatabaseManager;

readonly class AccountLock implements AccountLockInterface
{
    public function __construct(
        private DatabaseManager $database,
    )
    {
    }

    public function exclusive(int $accountId, callable $callback): mixed
    {
        return $this->database->transaction(static function () use ($accountId, $callback) {
            Account::query()->whereKey($accountId)->lockForUpdate()->first();

            // прочитанное до захвата замка могло устареть: под замком читаем только из базы
            CacheLocator::LocalCache()->dropAll();

            return $callback();
        });
    }
}
