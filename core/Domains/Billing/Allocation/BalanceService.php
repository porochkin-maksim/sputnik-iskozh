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

    /** @return array<int, float> Баланс в рублях по ID участка. */
    public function getBalances(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        $balances = array_fill_keys($accountIds, 0.0);
        $totals = $this->paymentService->getVerifiedNetTotals($accountIds);
        if ($totals === []) {
            return $balances;
        }

        $allocated = $this->allocationRepository->getActiveAllocatedSumsByAccountIds(array_keys($totals));
        foreach ($totals as $id => $total) {
            $balances[$id] = Kopecks::rubles(Kopecks::from($total) - Kopecks::from($allocated[$id] ?? 0.0));
        }

        return $balances;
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
