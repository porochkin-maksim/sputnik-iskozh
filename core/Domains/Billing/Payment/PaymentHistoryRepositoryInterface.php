<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

interface PaymentHistoryRepositoryInterface
{
    public function get(int $paymentId, bool $includeTargets): array;
}
