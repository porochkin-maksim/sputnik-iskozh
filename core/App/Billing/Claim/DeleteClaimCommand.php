<?php declare(strict_types=1);

namespace Core\App\Billing\Claim;

use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Exceptions\ValidationException;

readonly class DeleteClaimCommand
{
    public function __construct(
        private ClaimService         $claimService,
        private AllocationService    $allocationService,
        private AccountLockInterface $accountLock,
    )
    {
    }

    /**
     * Единственный путь удаления начисления: сначала сторно его списаний (деньги возвращаются на баланс),
     * затем удаление. Начисление закрытого периода со списаниями не удаляется.
     *
     * @throws ValidationException
     */
    public function execute(int $claimId): bool
    {
        $claim = $this->claimService->getById($claimId);
        if ($claim === null) {
            return false;
        }

        $accountId = $this->claimService->getAccountId($claim);
        if ($accountId === null) {
            throw new ValidationException([], 'Не определён лицевой счёт начисления');
        }

        return $this->accountLock->exclusive($accountId, function () use ($claimId): bool {
            // под замком начисление перечитывается: прочитанное снаружи могло устареть
            $claim = $this->claimService->getById($claimId);
            if ($claim === null) {
                return false;
            }

            $this->allocationService->reverseByClaim($claim);

            return $this->claimService->deleteById($claimId);
        });
    }
}
