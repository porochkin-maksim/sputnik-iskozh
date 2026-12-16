<?php declare(strict_types=1);

namespace Core\App\Billing\Invoice;

use Core\Domains\Billing\Kopecks;
use Core\App\Billing\Allocation\AllocateAllCommand;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Account\AccountIdEnum;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Period\PeriodService;

readonly class RecalcClaimsPaidCommand
{
    public function __construct(
        private InvoiceService       $invoiceService,
        private ClaimService         $claimService,
        private AllocationService    $allocationService,
        private AllocateAllCommand   $allocateAllCommand,
        private PaymentService       $paymentService,
        private PeriodService        $periodService,
        private AccountLockInterface $accountLock,
    )
    {
    }

    /**
     * Пересчитывает регулярные счета лицевого счёта во всех открытых периодах
     * и гасит с баланса всё, что можно (старый долг — первым).
     */
    public function executeForAccount(int $accountId): void
    {
        foreach ($this->periodService->getOpenPeriodsAsc() as $period) {
            $invoice = $this->invoiceService->search(
                InvoiceSearcher::make()
                    ->setAccountId($accountId)
                    ->setPeriodId($period->getId())
                    ->setType(InvoiceTypeEnum::REGULAR)
                    ->setLimit(1),
            )->getItems()->first();

            if ($invoice === null || $invoice->isLocked()) {
                continue;
            }

            $this->execute($invoice->getId(), false);
        }

        $this->allocateAllCommand->execute($accountId);
    }

    /**
     * Пересчитывает стоимость начислений счёта и его итоги; `paid` приводит к сумме действующих списаний.
     * С `$redistribute` — затем автосписание по всему лицевому счёту.
     */
    public function execute(int $invoiceId, bool $redistribute = true): void
    {
        $invoice = $this->findInvoice($invoiceId);
        if ($invoice === null || $invoice->isLocked()) {
            return;
        }

        $accountId = $invoice->getAccountId();

        $this->accountLock->exclusive($accountId, function () use ($invoiceId, $accountId, $redistribute): void {
            // под замком счёт перечитывается: прочитанное снаружи могло устареть
            $invoice = $this->findInvoice($invoiceId);
            if ($invoice === null || $invoice->isLocked()) {
                return;
            }

            if ($invoice->getType() === InvoiceTypeEnum::OUTCOME) {
                $this->recalcOutcome($invoice);

                return;
            }
            $claims = $this->recalcCosts($invoiceId);

            foreach ($claims as $claim) {
                $this->fitAllocationsToCost($claim->setInvoice($invoice), $accountId);
            }

            $this->claimService->saveCollection($claims);
            $this->recalcInvoice($invoice, $claims);

            if ($redistribute) {
                $this->allocateAllCommand->execute($accountId);
            }
        });
    }

    private function findInvoice(int $invoiceId): ?InvoiceEntity
    {
        return $this->invoiceService->search(
            new InvoiceSearcher()->setId($invoiceId)->setWithClaims(),
        )->getItems()->first();
    }

    /** Стоимость начисления = тариф × количество. */
    private function recalcCosts(int $invoiceId): ClaimCollection
    {
        $claims = $this->claimService->getByInvoiceIdSorted($invoiceId)->sortByServiceTypes();

        foreach ($claims as $claim) {
            if ($claim->isLocked()) {
                throw new \Core\Exceptions\ValidationException([], 'Начисление заблокировано');
            }
            if ($claim->getOriginalClaimId() !== null) {
                continue;
            }
            $claim->setQuantity($claim->getQuantity() ?? 1.00);
            $claim->setCost(Kopecks::round((float) $claim->getTariff() * (float) $claim->getQuantity()));
        }

        return $claims;
    }

    private function recalcOutcome(InvoiceEntity $invoice): void
    {
        $claims = $this->recalcCosts($invoice->getId());

        $totalCost = 0.0;
        foreach ($claims as $claim) {
            $claim->setPaid($claim->getCost());
            $totalCost += (float) $claim->getCost();
        }
        $this->claimService->saveCollection($claims);

        $invoice
            ->setCost(round($totalCost, 2))
            ->setPaid(round($totalCost, 2))
            ->setDebt(0.0)
            ->setRounding(0.0)
        ;
        $this->invoiceService->save($invoice);
    }

    /**
     * `paid` начисления — сумма его действующих списаний. Если стоимость стала меньше уже списанного,
     * списания сторнируются и начисление гасится заново на новую стоимость; излишек остаётся на балансе.
     * Начисление закрытого периода не трогаем: его списания заморожены.
     */
    private function fitAllocationsToCost(ClaimEntity $claim, int $accountId): void
    {
        $allocated = $this->allocationService->getPaid($claim);

        if ($claim->isLocked() || Kopecks::from($allocated) <= Kopecks::from((float) $claim->getCost())) {
            $claim->setPaid($allocated);

            return;
        }

        $this->allocationService->releaseExcess($claim, $this->paymentService->getVerifiedByAccount($accountId));
    }

    private function recalcInvoice(InvoiceEntity $invoice, ClaimCollection $claims): void
    {
        $totalCost  = 0.0;
        $totalPaid  = 0.0;
        $debtAmount = 0.0;
        foreach ($claims as $claim) {
            $totalCost += (float) $claim->getCost();
            $totalPaid += (float) $claim->getPaid();
            if ($claim->getService()?->getType()?->isDebt()) {
                $debtAmount += (float) $claim->getCost();
            }
        }

        $totalCost = Kopecks::round($totalCost);
        $totalPaid = Kopecks::round($totalPaid);
        if ($invoice->getAccountId() === AccountIdEnum::SNT->value) {
            $rounding    = 0.0;
            $invoiceCost = round($totalCost, 2);
        }
        else {
            $cents = $totalCost - (float) (int) $totalCost;
            if ($cents >= 0.50) {
                $rounding    = 1.0 - $cents;
                $invoiceCost = (float) ((int) $totalCost + 1);
            }
            else {
                $rounding    = -$cents;
                $invoiceCost = (float) (int) $totalCost;
            }
        }

        // debt пропорционально округлённой стоимости
        $adjustedDebt = $totalCost > 0
            ? round($debtAmount / $totalCost * $invoiceCost, 2)
            : 0.0;

        $invoice->setCost($invoiceCost);
        $invoice->setPaid($totalPaid);
        $invoice->setDebt($adjustedDebt);
        $invoice->setRounding($rounding);

        $this->invoiceService->save($invoice);
    }
}
