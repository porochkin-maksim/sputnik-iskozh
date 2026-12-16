<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Exceptions\ValidationException;

readonly class ReverseAllocationCommand
{
    public function __construct(
        private AllocationService             $allocationService,
        private AllocationRepositoryInterface $allocationRepository,
        private ClaimService                  $claimService,
        private AccountLockInterface          $accountLock,
    )
    {
    }

    /**
     * Сторнирует одно списание: запись остаётся, деньги возвращаются на баланс.
     *
     * @throws ValidationException
     */
    public function execute(int $allocationId, ?int $userId = null): void
    {
        $allocation = $this->allocationRepository->getById($allocationId);
        if ($allocation === null) {
            throw new ValidationException([], 'Списание не найдено');
        }

        $this->accountLock->exclusive($allocation->getAccountId(), function () use ($allocationId, $userId): void {
            // под замком списание перечитывается: его могли сторнировать, пока ждали замок
            $allocation = $this->allocationRepository->getById($allocationId);
            if ($allocation !== null) {
                $this->allocationService->reverse($allocation, $userId);
            }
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
