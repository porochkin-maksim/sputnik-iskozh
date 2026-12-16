<?php declare(strict_types=1);

namespace Core\Domains\Billing\Events;

final readonly class UnverifiedPaymentCreated
{
    public function __construct(public int $id)
    {
    }
}
