<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Core\Repositories\SearcherInterface;

readonly class PaymentService
{
    public function __construct(
        private PaymentRepositoryInterface $paymentRepository,
    )
    {
    }

    public function search(PaymentSearcher $searcher): PaymentSearchResponse
    {
        return $this->paymentRepository->search($searcher);
    }

    public function getById(?int $id): ?PaymentEntity
    {
        return $this->paymentRepository->getById($id);
    }

    public function findBySourceKey(string $sourceKey): ?PaymentEntity
    {
        return $this->paymentRepository->findBySourceKey($sourceKey);
    }

    public function save(PaymentEntity $payment): PaymentEntity
    {
        return $this->paymentRepository->save($payment);
    }

    public function deleteById(?int $id): bool
    {
        return $this->paymentRepository->deleteById($id);
    }

    /** @return array<int, float> */
    public function getVerifiedNetTotals(array $accountIds): array
    {
        return $this->paymentRepository->getVerifiedNetTotals($accountIds);
    }

    public function getVerifiedByAccount(?int $accountId): PaymentCollection
    {
        return $this->search(new PaymentSearcher()
            ->setAccountId($accountId)
            ->addWhere('verified', SearcherInterface::EQUALS, true),
        )->getItems();
    }
}
