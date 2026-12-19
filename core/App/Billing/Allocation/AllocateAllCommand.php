<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

use Core\Domains\Billing\Kopecks;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class AllocateAllCommand
{
    public function __construct(
        private AllocationService    $allocationService,
        private BalanceService       $balanceService,
        private InvoiceService       $invoiceService,
        private ClaimService         $claimService,
        private PaymentService       $paymentService,
        private AccountLockInterface $accountLock,
    )
    {
    }

    /**
     * Автосписание: гасит с баланса лицевого счёта всё, что можно.
     * Порядок: период по дате начала → приоритет услуги; поступления — FIFO.
     * Закрытые периоды и расходные счета не трогает. Повторный запуск ничего не меняет.
     * С `$invoiceId` — только начисления этого счёта.
     *
     * @throws ValidationException
     */
    public function execute(int $accountId, ?int $userId = null, ?int $invoiceId = null, ?int $expectedBalance = null, ?int $expectedClaims = null): void
    {
        $this->accountLock->exclusive($accountId, function () use ($accountId, $userId, $invoiceId, $expectedBalance, $expectedClaims): void {
            $balance = Kopecks::from($this->balanceService->getBalance($accountId));
            if ($expectedBalance !== null && $expectedBalance !== $balance) {
                throw new ValidationException([], 'Баланс участка изменился. Обновите предварительный расчёт');
            }
            if ($expectedClaims !== null) {
                $claimsTotal = 0;
                foreach ($this->getPayableInvoices($accountId, $invoiceId) as $invoice) {
                    foreach ($this->claimService->getByInvoiceIdSorted($invoice->getId()) as $claim) {
                        $claimCost = Kopecks::from((float) $claim->getPayable()) - Kopecks::from((float) ($claim->getPaid() ?? 0));
                        if ($claimCost > 0) {
                            $claimsTotal += $claimCost;
                        }
                    }
                }
                if ($expectedClaims !== $claimsTotal) {
                    throw new ValidationException([], 'Сумма услуг изменилась. Обновите предварительный расчёт');
                }
            }
            if ($balance <= 0) {
                return;
            }

            $payments = $this->paymentService->getVerifiedByAccount($accountId);
            $pool = $this->allocationService->prepareFifo($payments);

            foreach ($this->getPayableInvoices($accountId, $invoiceId) as $invoice) {
                $claims = $this->claimService->getByInvoiceIdSorted($invoice->getId())->sortByServiceTypes();

                foreach ($claims as $claim) {
                    if ($claim->isLocked()) {
                        continue;
                    }

                    $balance -= Kopecks::from($this->allocationService->allocateFifo($claim->setInvoice($invoice), $payments, null, $userId, $pool));
                    if ($balance <= 0) {
                        return;
                    }
                }
            }
        });
    }

    /**
     * @return InvoiceEntity[]
     */
    private function getPayableInvoices(int $accountId, ?int $invoiceId): array
    {
        $invoices = [];
        $found    = $this->invoiceService->search(
            new InvoiceSearcher()->setAccountId($accountId)->setWithPeriod(),
        )->getItems();

        foreach ($found as $invoice) {
            if ($invoice->isLocked() || $invoice->getType() === InvoiceTypeEnum::OUTCOME) {
                continue;
            }
            if ($invoiceId !== null && $invoice->getId() !== $invoiceId) {
                continue;
            }

            $invoices[] = $invoice;
        }

        usort($invoices, static fn(InvoiceEntity $a, InvoiceEntity $b) => [
                $a->getPeriod()?->getStartAt()?->getTimestamp() ?? PHP_INT_MAX,
                $a->getId(),
            ] <=> [
                $b->getPeriod()?->getStartAt()?->getTimestamp() ?? PHP_INT_MAX,
                $b->getId(),
            ]);

        return $invoices;
    }
}
