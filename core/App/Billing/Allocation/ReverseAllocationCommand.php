<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Domains\Billing\Kopecks;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Exceptions\ValidationException;

readonly class ReverseAllocationCommand
{
    public function __construct(
        private AllocationService             $allocationService,
        private AllocationRepositoryInterface $allocationRepository,
        private ClaimService                  $claimService,
        private AccountLockInterface          $accountLock,
        private BalanceService                $balance,
    )
    {
    }

    /**
     * Сторнирует одно списание: запись остаётся, деньги возвращаются на баланс.
     *
     * @throws ValidationException
     */
    public function execute(int $allocationId, ?int $userId = null, ?int $paymentId = null, ?string $reason = null, ?int $expectedFree = null, ?int $expectedAmount = null): void
    {
        $allocation = $this->allocationRepository->getById($allocationId);
        if ($allocation === null) {
            throw new ValidationException([], 'Списание не найдено');
        }

        $this->accountLock->exclusive($allocation->getAccountId(), function () use ($allocationId, $userId, $paymentId, $reason, $expectedFree, $expectedAmount): void {
            // под замком списание перечитывается: его могли сторнировать, пока ждали замок
            $allocation = $this->allocationRepository->getById($allocationId);
            if (!$allocation || $allocation->isReversed() || ($paymentId !== null && $allocation->getPaymentId() !== $paymentId)) {
                throw new ValidationException([], 'Списание уже сторнировано или не относится к этому платежу');
            }
            if ($expectedAmount !== null && $expectedAmount !== Kopecks::from((float) $allocation->getAmount())) {
                throw new ValidationException([], 'Сумма списания изменилась. Обновите предварительный расчёт');
            }
            if ($expectedFree !== null) {
                $free = $allocation->getPaymentId() ? Kopecks::from($this->balance->getFreeAmount($allocation->getPaymentId())) : null;
                if ($expectedFree !== $free) {
                    throw new ValidationException([], 'Свободная сумма платежа изменилась. Обновите предварительный расчёт');
                }
            }
            if ($reason !== null) {
                $reason = trim($reason);
                if ($reason === '' || mb_strlen($reason) > 255) {
                    throw new ValidationException([], 'Укажите причину сторно');
                }
                $allocation->withCorrection($reason, bin2hex(random_bytes(16)));
            }
            $this->allocationService->reverse($allocation, $userId);
        });
    }

    /**
     * Сторнирует все действующие списания начисления.
     *
     * @throws ValidationException
     */
    public function forClaim(int $claimId, ?int $userId = null): void
    {
        $claim     = $this->claimService->getById($claimId);
        $accountId = $claim ? $this->claimService->getAccountId($claim) : null;
        if ($claim === null || $accountId === null) {
            throw new ValidationException([], 'Услуга не найдена');
        }

        $this->accountLock->exclusive($accountId, function () use ($claimId, $userId): void {
            // под замком начисление перечитывается: прочитанное снаружи могло устареть
            $claim = $this->claimService->getById($claimId);
            if ($claim !== null) {
                $this->allocationService->reverseByClaim($claim, $userId);
            }
        });
    }
}
