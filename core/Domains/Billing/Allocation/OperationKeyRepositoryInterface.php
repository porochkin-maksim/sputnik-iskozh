<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

interface OperationKeyRepositoryInterface
{
    public function findByKey(string $key): ?array;

    public function store(string $key, array $payload): void;
}
