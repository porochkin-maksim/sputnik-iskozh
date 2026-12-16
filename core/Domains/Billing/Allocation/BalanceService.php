<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Domains\Billing\Kopecks;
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

        $verifiedTotal = 0;
        foreach ($payments as $payment) {
            $verifiedTotal += Kopecks::from((float) $payment->getNetCost());
        }
        $allocated     = $this->allocationRepository->getActiveAllocatedSumByAccountId($accountId);

        return Kopecks::rubles($verifiedTotal - Kopecks::from($allocated));
    }

    public function getFreeAmount(int $paymentId): float
    {
        $payment = $this->paymentService->getById($paymentId);

        if (!$payment?->isVerified()) {
            return 0.0;
        }

        $cost = $payment->getNetCost();
        $allocated = $this->allocationRepository->getActiveAllocatedSumByPaymentId($paymentId);

        return Kopecks::rubles(Kopecks::from($cost) - Kopecks::from($allocated));
    }
}
