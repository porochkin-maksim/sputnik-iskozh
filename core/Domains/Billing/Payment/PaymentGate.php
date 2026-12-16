<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Core\Domains\Access\PermissionEnum;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use lc;

readonly class PaymentGate
{
    public function __construct(
        private AllocationRepositoryInterface $allocationRepository,
    )
    {
    }

    public function assertCanEdit(?int $paymentId): void
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        if ($paymentId && $this->allocationRepository->hasActiveByPaymentId($paymentId)) {
            abort(403, 'Нельзя редактировать платёж, по которому есть списания');
        }
    }
}
