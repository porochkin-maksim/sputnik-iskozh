<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Contracts\AccountLockInterface;
use Core\Contracts\DbServiceInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Throwable;

readonly class ResetPeriodPaymentsCommand
{
    public function __construct(
        private InvoiceService       $invoiceService,
        private ClaimService         $claimService,
        private AllocationService    $allocationService,
        private AccountLockInterface $accountLock,
        private DbServiceInterface   $dbService,
    )
    {
    }

    /**
     * Сторнирует все действующие списания на начисления периода: деньги возвращаются на балансы.
     * Целиком или никак; для закрытого периода — отказ. Расходные счета не участвуют.
     *
     * @return array{invoices: int, claims: int, returned: float}
     *
     * @throws Throwable
     */
    public function execute(int $periodId): array
    {
        return $this->dbService->transaction(function () use ($periodId): array {
            $result = ['invoices' => 0, 'claims' => 0, 'returned' => 0.0];

            foreach ($this->invoiceService->getByPeriodId($periodId) as $invoice) {
                if ($invoice->getType() === InvoiceTypeEnum::OUTCOME) {
                    continue;
                }

                $this->accountLock->exclusive($invoice->getAccountId(), function () use ($invoice, &$result): void {
                    foreach ($this->claimService->getByInvoiceId($invoice->getId()) as $claim) {
                        $result['returned'] += $this->allocationService->reverseByClaim($claim);
                        $result['claims']++;
                    }
                });

                $result['invoices']++;
            }

            $result['returned'] = round($result['returned'], 2);

            return $result;
        });
    }
}
