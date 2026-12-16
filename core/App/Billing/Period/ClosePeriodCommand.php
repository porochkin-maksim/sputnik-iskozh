<?php declare(strict_types=1);

namespace Core\App\Billing\Period;

use Carbon\Carbon;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimFactory;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceFactory;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Period\PeriodEntity;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\Billing\Service\ServiceCatalogService;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Exceptions\ValidationException;

readonly class ClosePeriodCommand
{
    public function __construct(
        private \Core\Contracts\DbServiceInterface $database,
        private PeriodService           $periodService,
        private InvoiceService          $invoiceService,
        private ClaimService            $claimService,
        private ClaimFactory            $claimFactory,
        private InvoiceFactory          $invoiceFactory,
        private ServiceCatalogService   $serviceService,
        private RecalcClaimsPaidCommand $recalcClaimsPaidCommand,
    )
    {
    }

    /**
     * @throws ValidationException
     */
    public function execute(int $periodId, int $userId): void
    {
        $this->database->transaction(fn() => $this->close($periodId, $userId));
    }

    private function close(int $periodId, int $userId): void
    {
        $period = $this->periodService->lockForClosing($periodId);

        if ($period === null) {
            throw new ValidationException([], 'Период не найден');
        }

        if ($period->isClosed()) {
            throw new ValidationException([], 'Период уже закрыт');
        }

        $nextPeriod = $this->periodService->getOpenPeriodsAsc()
            ->filter(static fn(PeriodEntity $candidate) => $candidate->getId() !== $periodId
                && $candidate->getStartAt() > $period->getStartAt())
            ->first();

        $invoices = $this->invoiceService->search(
            InvoiceSearcher::make()
                ->setPeriodId($periodId)
                ->setWithAccount(),
        )->getItems();

        $accountIds = [];
        foreach ($invoices as $invoice) {
            $accountId = $invoice->getAccountId();
            $accountIds[$accountId] = $accountId;

            if ($invoice->getType() !== InvoiceTypeEnum::OUTCOME) {
                $this->migrateUnpaidClaimsToNextPeriod($invoice, $nextPeriod, $period->getName());
            }
        }

        $period
            ->setIsClosed(true)
            ->setClosedAt(Carbon::now())
            ->setClosedBy($userId)
        ;

        $this->periodService->save($period);

        $this->lockPeriodEntities($periodId);

        foreach ($accountIds as $accountId) {
            $this->recalcClaimsPaidCommand->executeForAccount($accountId);
        }
    }

    private function lockPeriodEntities(int $periodId): void
    {
        $this->invoiceService->lockByPeriodId($periodId);
        $this->claimService->lockByPeriodId($periodId);
    }

    private function migrateUnpaidClaimsToNextPeriod(
        InvoiceEntity $closedInvoice,
        ?PeriodEntity $nextPeriod,
        string        $closedPeriodName,
    ): void
    {
        $claims = $this->claimService->getByInvoiceIdSorted($closedInvoice->getId())
            ->filter(static fn(ClaimEntity $c) => ($c->getDelta() ?? 0.0) > 0)
        ;

        if ($claims->isEmpty()) {
            return;
        }

        if (!$nextPeriod) {
            throw new ValidationException([], 'Для переноса долга нужен следующий открытый период');
        }
        $nextDebtService = $this->serviceService->getByPeriodIdAndType(
            $nextPeriod->getId(),
            ServiceTypeEnum::DEBT,
        );
        if (!$nextDebtService) {
            throw new ValidationException([], 'В следующем периоде нет услуги DEBT');
        }

        $nextInvoice = $this->invoiceService->search(
            InvoiceSearcher::make()
                ->setPeriodId($nextPeriod->getId())
                ->setAccountId($closedInvoice->getAccountId())
                ->setType($closedInvoice->getType())
                ->setServiceId($closedInvoice->getServiceId())
                ->setLimit(1),
        )->getItems()->first();

        if ($nextInvoice === null) {
            if ($closedInvoice->getType() !== InvoiceTypeEnum::REGULAR) {
                throw new ValidationException([], 'Нет соответствующего сервисного счёта для переноса долга');
            }

            $nextInvoice = $this->invoiceFactory->makeDefault()
                ->setAccountId($closedInvoice->getAccountId())
                ->setPeriodId($nextPeriod->getId())
                ->setType(InvoiceTypeEnum::REGULAR);

            $nextInvoice = $this->invoiceService->save($nextInvoice);
        }

        if ($nextInvoice->isLocked()) {
            throw new ValidationException([], 'Счёт для переноса долга закрыт');
        }

        foreach ($claims as $claim) {
            $delta          = $claim->getDelta();
            $oldService     = $claim->getService();
            $newServiceName = $claim->getOriginalClaimId() !== null
                ? ($claim->getName() ?: $oldService?->getName())
                : sprintf(
                    '%s (долг за период %s)',
                    $oldService?->getName() ?: $oldService?->getType()?->name() ?: 'Услуга',
                    $closedPeriodName,
                );

            $debtClaim = $this->claimFactory->makeDefault()
                ->setQuantity(1.0)
                ->setInvoiceId($nextInvoice->getId())
                ->setServiceId($nextDebtService->getId())
                ->setOriginalServiceId($claim->getEffectiveServiceId())
                ->setOriginalClaimId($claim->getId())
                ->setTariff($delta)
                ->setCost($delta)
                ->setName($newServiceName)
            ;

            $saved = $this->claimService->save($debtClaim);
            if ($saved->getCost() !== $delta || $saved->getOriginalClaimId() !== $claim->getId()) {
                throw new ValidationException([], 'Не удалось сверить перенос долга');
            }
        }

        if ($nextInvoice->getType() !== InvoiceTypeEnum::REGULAR) {
            $this->recalcClaimsPaidCommand->execute($nextInvoice->getId(), false);
        }
    }
}
