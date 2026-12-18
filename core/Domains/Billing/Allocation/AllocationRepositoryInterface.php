<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Repositories\SearcherInterface;

interface AllocationRepositoryInterface
{
    public function search(SearcherInterface $searcher): AllocationSearchResponse;

    /** Только вставка новой записи: списание неизменяемо. */
    public function create(AllocationEntity $allocation): AllocationEntity;

    /** @param non-empty-list<AllocationEntity> $allocations */
    public function createForClaim(array $allocations): void;

    /** Фиксирует сторно (reversed_at/reversed_by) один раз; остальные поля не меняются. */
    public function markReversed(AllocationEntity $allocation): AllocationEntity;

    public function getById(?int $id): ?AllocationEntity;

    public function getActiveAllocatedSumByPaymentId(int $paymentId): float;

    public function getActiveAllocatedSumByClaimId(int $claimId): float;

    /** @return array<int, float> */
    public function getActiveAllocatedSumsByAccountIds(array $accountIds): array;

    public function getActiveAllocatedSumByAccountId(int $accountId): float;

    /** Действующие списания на начисление прямым запросом, мимо локального кэша. */
    public function getActiveByClaimId(int $claimId): AllocationCollection;

    /** Действующие списания из поступления прямым запросом, мимо локального кэша. */
    public function getActiveByPaymentId(int $paymentId): AllocationCollection;

    /**
     * @param int[] $paymentIds
     *
     * @return array<int, float> сумма действующих списаний по id поступления
     */
    public function getActiveAllocatedSumsByPaymentIds(array $paymentIds): array;

    public function hasActiveByPaymentId(int $paymentId): bool;

    public function hasActiveByClaimId(int $claimId): bool;
}
