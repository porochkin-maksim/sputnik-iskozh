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
    public function execute(int $claimId, ?int $expectedInvoiceId = null, bool $onlyUnpaid = false): bool
    {
        $claim = $this->claimService->getById($claimId);
        if ($claim === null) {
            return false;
        }

        $accountId = $this->claimService->getAccountId($claim);
        if ($accountId === null) {
            throw new ValidationException([], 'Не определён лицевой счёт начисления');
        }

        return $this->accountLock->exclusive($accountId, function () use ($claimId, $accountId, $expectedInvoiceId, $onlyUnpaid): bool {
            // под замком начисление перечитывается: прочитанное снаружи могло устареть
            $claim = $this->claimService->getById($claimId);
            if ($claim === null) {
                return false;
            }

            if ($claim->isLocked() || $this->claimService->getAccountId($claim) !== $accountId
                || ($expectedInvoiceId !== null && $claim->getInvoiceId() !== $expectedInvoiceId)) {
                throw new ValidationException([], 'Начисление заблокировано или принадлежит другому счёту');
            }
            if ($onlyUnpaid && ($claim->getPaid() > 0 || $this->allocationService->getPaid($claim) > 0)) {
                return false;
            }
            $this->allocationService->reverseByClaim($claim);

            return $this->claimService->deleteById($claimId);
        });
    }
}
