<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class ReallocateCommand
{
    public function __construct(
        private AllocationRepositoryInterface $allocations,
        private AllocationService $service,
        private ClaimService $claims,
        private PaymentService $payments,
        private AccountLockInterface $lock,
    )
    {
    }

    public function execute(int $id, int $targetId, string $reason, int $userId, ?int $paymentId = null): AllocationEntity
    {
        $accountId = $this->allocations->getById($id)?->getAccountId();
        if (!$accountId) {
            throw new ValidationException([], 'Списание не найдено');
        }

        return $this->lock->exclusive($accountId, function () use ($id, $targetId, $reason, $userId, $accountId, $paymentId): AllocationEntity {
            $original = $this->allocations->getById($id);
            $target = $this->claims->getById($targetId);
            $payment = $original?->getPaymentId() ? $this->payments->getById($original->getPaymentId()) : null;
            if (!$original || !$target || !$payment || $original->isReversed()
                || ($paymentId !== null && $paymentId !== $payment->getId())
                || $payment->getAccountId() !== $accountId || $this->claims->getAccountId($target) !== $accountId) {
                throw new ValidationException([], 'Невозможно перераспределить это списание на выбранное начисление');
            }

            return $this->service->reallocate($original, $payment, $target, $reason, $userId);
        });
    }
}
