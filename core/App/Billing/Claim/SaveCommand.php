<?php declare(strict_types=1);

namespace Core\App\Billing\Claim;

use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\BillingDecimal;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimFactory;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Exceptions\ValidationException;

readonly class SaveCommand
{
    public function __construct(
        private ClaimService   $claimService,
        private ClaimFactory   $claimFactory,
        private SaveValidator  $validator,
        private InvoiceService $invoiceService,
        private AccountLockInterface $accountLock,
        private RecalcClaimsPaidCommand $recalcClaimsPaid,
    )
    {
    }

    /**
     * @throws ValidationException
     */
    public function execute(
        ?int    $id,
        ?int    $invoiceId,
        ?int    $serviceId,
        ?float  $tariff,
        ?float  $cost,
        ?string $name,
        ?float  $quantity = null,
    ): ?ClaimEntity
    {
        $this->validator->validate($invoiceId, $serviceId, $tariff, $cost, $name, $quantity);

        $accountId = $this->invoiceService->getById($invoiceId)?->getAccountId();
        if ($accountId === null) {
            throw new ValidationException([], 'Счёт не найден');
        }

        return $this->accountLock->exclusive($accountId, fn() => $this->save(
            $accountId, $id, $invoiceId, $serviceId, $tariff ?? $cost, $name, $quantity,
        ));
    }

    private function save(
        int $accountId,
        ?int $id,
        int $invoiceId,
        int $serviceId,
        float $tariff,
        ?string $name,
        float $quantity,
    ): ?ClaimEntity
    {
        $invoice = $this->invoiceService->search(
            InvoiceSearcher::make()->setId($invoiceId)->setWithPeriod()->setLimit(1),
        )->getItems()->first();
        if ( ! $invoice || $invoice->getAccountId() !== $accountId || $invoice->isLocked()) {
            throw new ValidationException([], 'Счёт недоступен для редактирования');
        }

        $isNew = $id === null;

        $claim = $isNew
            ? $this->claimFactory->makeDefault()
                ->setInvoiceId($invoiceId)
                ->setServiceId($serviceId)
            : $this->claimService->getById($id);

        if ($claim === null) {
            return null;
        }

        if ($claim->getOriginalClaimId() !== null || $claim->isLocked() || $claim->getInvoiceId() !== $invoiceId) {
            throw new ValidationException([], 'Начисление заблокировано или принадлежит другому счёту');
        }

        $claim
            ->setName($name)
            ->setTariff($tariff)
            ->setQuantity($quantity)
        ;

        $claim->setCost(BillingDecimal::cost($claim->getTariff(), $quantity));

        $saved = $this->claimService->save($claim);

        if ($saved->getInvoiceId()) {
            $this->recalcClaimsPaid->execute($saved->getInvoiceId(), true);
        }

        return $saved;
    }
}
