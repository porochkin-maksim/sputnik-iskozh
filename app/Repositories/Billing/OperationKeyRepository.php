<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use Core\Domains\Billing\Allocation\OperationKeyRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class OperationKeyRepository implements OperationKeyRepositoryInterface
{
    public function findByKey(string $key): ?array
    {
        $payload = DB::table('billing_operation_keys')->where('key', $key)->value('payload');

        return $payload === null ? null : json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }

    public function store(string $key, array $payload): void
    {
        DB::table('billing_operation_keys')->insert([
            'key' => $key,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
