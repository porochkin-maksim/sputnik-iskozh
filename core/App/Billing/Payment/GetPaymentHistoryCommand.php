<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Domains\Billing\Payment\PaymentHistoryRepositoryInterface;

readonly class GetPaymentHistoryCommand
{
    public function __construct(private PaymentHistoryRepositoryInterface $history)
    {
    }

    public function execute(int $paymentId, bool $includeTargets): array
    {
        return $this->history->get($paymentId, $includeTargets);
    }
}
