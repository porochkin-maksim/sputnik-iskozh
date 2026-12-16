<?php declare(strict_types=1);

namespace Core\Domains\Billing\Events;

final readonly class PaymentExportFailed
{
    public function __construct(public int $id)
    {
    }
}
