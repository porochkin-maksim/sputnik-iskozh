<?php declare(strict_types=1);

namespace Core\App\Billing\Invoice;

use App\Jobs\Billing\CreateClaimsAndPaymentsForRegularInvoiceJob;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceFactory;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Exceptions\ValidationException;

readonly class SaveCommand
{
    public function __construct(
        private InvoiceFactory $invoiceFactory,
        private InvoiceService $invoiceService,
        private SaveValidator $validator,
        private AccountLockInterface $accountLock,
    )
    {
    }

    public function execute(
        ?int $id,
        int $periodId,
        int $accountId,
        ?int $type,
        ?string $name,
    ): ?InvoiceEntity {
        $this->validator->validate($periodId, $accountId, $type, $name);

        if ($id !== null) {
            return $this->accountLock->exclusive($accountId, function () use ($id, $accountId, $periodId, $name): ?InvoiceEntity {
                $invoice = $this->invoiceService->getById($id);
                if ( ! $invoice) {
                    return null;
                }
                if ($invoice->isLocked() || $invoice->getAccountId() !== $accountId || $invoice->getPeriodId() !== $periodId) {
                    throw new ValidationException([], 'Проверьте участок, период и доступность счёта');
                }

                return $this->invoiceService->save($invoice->setName($name));
            });
        }

        $invoice = $this->invoiceFactory->makeDefault()
            ->setType(InvoiceTypeEnum::tryFrom($type))
            ->setPeriodId($periodId)
            ->setAccountId($accountId)
            ->setName($name);

        $invoice = $this->invoiceService->save($invoice);
        CreateClaimsAndPaymentsForRegularInvoiceJob::dispatchIfNeeded($invoice->getId());

        return $invoice;
    }
}
