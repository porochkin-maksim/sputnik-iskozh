<?php declare(strict_types=1);

namespace App\Http\Resources\Admin\Allocations;

use App\Http\Resources\AbstractResource;
use Core\Domains\Billing\Allocation\AllocationEntity;

/**
 * Списание из поступления на начисление. Форма совпадает с прежней «транзакцией» — её читает админка.
 */
readonly class AllocationResource extends AbstractResource
{
    public function __construct(
        private AllocationEntity $allocation,
        private ?int             $invoiceId = null,
    )
    {
    }

    public function jsonSerialize(): array
    {
        return [
            'id'        => $this->allocation->getId(),
            'paymentId' => $this->allocation->getPaymentId(),
            'claimId'   => $this->allocation->getClaimId(),
            'invoiceId' => $this->invoiceId,
            'name'      => $this->allocation->getClaimName() ? : 'Услуга №' . $this->allocation->getClaimId(),
            'cost'      => $this->allocation->getAmount(),
            'createdAt' => $this->formatDateTimeForRender($this->allocation->getCreatedAt()),
        ];
    }
}
