<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Domains\Billing\Kopecks;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class AllocateCommand
{
    public function __construct(
        private AllocationService    $allocationService,
        private ClaimService         $claimService,
        private PaymentService       $paymentService,
        private AccountLockInterface $accountLock,
    )
    {
    }

    /**
     * Списывает сумму с баланса лицевого счёта на начисление: свободные остатки поступлений по FIFO.
     * Либо списана вся сумма, либо не изменилось ничего.
     *
     * @throws ValidationException
     */
    public function execute(int $claimId, float $amount, ?int $userId = null, ?int $expectedAccountId = null): void
    {
        if ($amount <= 0 || Kopecks::round($amount) !== $amount) {
            throw new ValidationException([], 'Сумма оплаты должна быть положительной');
        }

        $claim     = $this->claimService->getById($claimId);
        $accountId = $claim ? $this->claimService->getAccountId($claim) : null;
        if ($claim === null || $accountId === null || ($expectedAccountId !== null && $accountId !== $expectedAccountId)) {
            throw new ValidationException([], 'Услуга не найдена');
        }

        $this->accountLock->exclusive($accountId, function () use ($claimId, $accountId, $amount, $userId): void {
            // под замком начисление перечитывается: прочитанное снаружи могло устареть
            $claim = $this->claimService->getById($claimId);
            if ($claim === null || $claim->isLocked() || $this->claimService->getAccountId($claim) !== $accountId) {
                throw new ValidationException([], 'Период закрыт, редактирование невозможно');
            }

            $remaining = Kopecks::from((float) $claim->getPayable()) - Kopecks::from($this->allocationService->getPaid($claim));
            if (Kopecks::from($amount) > $remaining) {
                throw new ValidationException([], 'Сумма оплаты превышает остаток по услуге');
            }

            $allocated = $this->allocationService->allocateFifo(
                $claim,
                $this->paymentService->getVerifiedByAccount($accountId),
                $amount,
                $userId,
            );

            if (Kopecks::from($amount) !== Kopecks::from($allocated)) {
                throw new ValidationException([], 'Недостаточно свободных средств на счету');
            }
        });
    }
}
