<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Domains\Billing\Payment\PaymentService;

readonly class BalanceService
{
    public function __construct(
        private PaymentService                $paymentService,
        private AllocationRepositoryInterface $allocationRepository,
    )
    {
    }

    public function getBalance(int $accountId): float
    {
        $payments = $this->paymentService->getVerifiedByAccount($accountId);

        if ($payments->isEmpty()) {
            return 0.0;
        }

        $verifiedTotal = $payments->getTotalCost();
        $allocated     = $this->allocationRepository->getActiveAllocatedSumByAccountId($accountId);

        return round($verifiedTotal - $allocated, 2);
    }

    public function getFreeAmount(int $paymentId): float
    {
        $payment = $this->paymentService->getById($paymentId);

        if ($payment === null) {
            return 0.0;
        }

        $cost = (float) ($payment->getCost() ?? 0.0);
        $allocated = $this->allocationRepository->getActiveAllocatedSumByPaymentId($paymentId);

        return $cost - $allocated;
    }
}
