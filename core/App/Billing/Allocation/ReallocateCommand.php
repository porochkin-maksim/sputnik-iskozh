<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Kopecks;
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
        private BalanceService $balance,
    )
    {
    }

    public function execute(int $id, int $targetId, string $reason, int $userId, ?int $paymentId = null, ?int $expectedFree = null, ?int $expectedTargetRemaining = null, ?int $expectedAmount = null): AllocationEntity
    {
        $accountId = $this->allocations->getById($id)?->getAccountId();
        if (!$accountId) {
            throw new ValidationException([], 'Списание не найдено');
        }

        return $this->lock->exclusive($accountId, function () use ($id, $targetId, $reason, $userId, $accountId, $paymentId, $expectedFree, $expectedTargetRemaining, $expectedAmount): AllocationEntity {
            $original = $this->allocations->getById($id);
            $target = $this->claims->getById($targetId);
            $payment = $original?->getPaymentId() ? $this->payments->getById($original->getPaymentId()) : null;
            if (!$original || !$target || !$payment || $original->isReversed()
                || ($paymentId !== null && $paymentId !== $payment->getId())
                || $payment->getAccountId() !== $accountId || $this->claims->getAccountId($target) !== $accountId) {
                throw new ValidationException([], 'Невозможно перераспределить это списание на выбранное начисление');
            }
            if ($expectedAmount !== null && $expectedAmount !== Kopecks::from((float) $original->getAmount())) {
                throw new ValidationException([], 'Сумма списания изменилась. Обновите предварительный расчёт');
            }
            if ($expectedFree !== null && $expectedFree !== Kopecks::from($this->balance->getFreeAmount($payment->getId()))) {
                throw new ValidationException([], 'Свободная сумма платежа изменилась. Обновите предварительный расчёт');
            }
            if ($expectedTargetRemaining !== null) {
                $remaining = Kopecks::from((float) $target->getPayable()) - Kopecks::from((float) ($target->getPaid() ?? 0));
                if ($expectedTargetRemaining !== $remaining) {
                    throw new ValidationException([], 'Остаток выбранного начисления изменился. Обновите предварительный расчёт');
                }
            }

            return $this->service->reallocate($original, $payment, $target, $reason, $userId);
        });
    }
}
