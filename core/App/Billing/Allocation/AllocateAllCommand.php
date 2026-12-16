<?php declare(strict_types=1);

namespace Core\App\Billing\Allocation;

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
    private const float KOPECK = 0.01;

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
    public function execute(int $accountId, ?int $userId = null, ?int $invoiceId = null): void
    {
        $this->accountLock->exclusive($accountId, function () use ($accountId, $userId, $invoiceId): void {
            $balance = $this->balanceService->getBalance($accountId);
            if ($balance < self::KOPECK) {
                return;
            }

            $payments = $this->paymentService->getVerifiedByAccount($accountId);

            foreach ($this->getPayableInvoices($accountId, $invoiceId) as $invoice) {
                $claims = $this->claimService->getByInvoiceIdSorted($invoice->getId())->sortByServiceTypes();

                foreach ($claims as $claim) {
                    if ($claim->isLocked()) {
                        continue;
                    }

                    $balance -= $this->allocationService->allocateFifo($claim->setInvoice($invoice), $payments, null, $userId);
                    if ($balance < self::KOPECK) {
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
