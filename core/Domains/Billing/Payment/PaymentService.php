<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use App\Models\Billing\Payment;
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

    public function save(PaymentEntity $payment): PaymentEntity
    {
        return $this->paymentRepository->save($payment);
    }

    public function deleteById(?int $id): bool
    {
        return $this->paymentRepository->deleteById($id);
    }

    public function lockByPeriodId(int $periodId): void
    {
        $this->paymentRepository->lockByPeriodId($periodId);
    }

    public function getVerifiedByAccount(?int $accountId): PaymentCollection
    {
        return $this->search(new PaymentSearcher()
            ->setAccountId($accountId)
            ->addWhere(Payment::VERIFIED, SearcherInterface::EQUALS, true),
        )->getItems();
    }
}
