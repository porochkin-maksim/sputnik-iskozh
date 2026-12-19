<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Core\Repositories\SearcherInterface;

interface PaymentRepositoryInterface
{
    public function search(SearcherInterface $searcher): PaymentSearchResponse;

    /** @return array<int, float> */
    public function getVerifiedNetTotals(array $accountIds): array;

    public function save(PaymentEntity $payment): PaymentEntity;

    public function getById(?int $id): ?PaymentEntity;

    public function findBySourceKey(string $sourceKey): ?PaymentEntity;

    public function getByIds(array $ids): PaymentSearchResponse;

    public function recordDebit(int $paymentId, string $kind, float $amount, string $reference, string $reason, int $userId): void;

    /** @return int ID участка нового поступления */
    public function reissue(int $id, int $invoiceId, string $number, string $reason, int $actor, ?int $expectedFree = null, ?int $expectedCost = null): int;

    public function deleteById(?int $id): bool;
}
