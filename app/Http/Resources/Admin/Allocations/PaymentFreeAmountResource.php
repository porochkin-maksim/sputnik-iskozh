<?php declare(strict_types=1);

namespace App\Http\Resources\Admin\Allocations;

use App\Http\Resources\AbstractResource;
use Core\Domains\Billing\Payment\PaymentEntity;

/**
 * Свободный остаток поступления — деньги на балансе лицевого счёта («аванс»). Вычисляется, строкой не хранится.
 */
readonly class PaymentFreeAmountResource extends AbstractResource
{
    public function __construct(
        private PaymentEntity $payment,
        private float         $freeAmount,
    )
    {
    }

    public function jsonSerialize(): array
    {
        return [
            'id'        => 'free-' . $this->payment->getId(),
            'paymentId' => $this->payment->getId(),
            'claimId'   => null,
            'invoiceId' => null,
            'name'      => 'Аванс',
            'cost'      => $this->freeAmount,
            'createdAt' => $this->formatDateTimeForRender($this->payment->getPaidAt() ?? $this->payment->getCreatedAt()),
        ];
    }
}
