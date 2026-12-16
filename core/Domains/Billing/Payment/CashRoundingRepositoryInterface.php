<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

interface CashRoundingRepositoryInterface
{
    /** @param array<int, int> $parts Копейки по идентификаторам начислений. */
    public function apply(int $invoiceId, int $paymentId, int $actor, array $parts): void;

    public function reverse(int $paymentId, int $actor, string $reason): void;
}
