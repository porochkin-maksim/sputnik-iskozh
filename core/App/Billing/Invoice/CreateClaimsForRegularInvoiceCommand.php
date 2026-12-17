<?php declare(strict_types=1);

namespace Core\App\Billing\Invoice;

use Core\Domains\Billing\BillingDecimal;
use Core\Domains\Account\AccountService;
use Core\Domains\Billing\Claim\ClaimFactory;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Service\ServiceCatalogService;
use Core\Domains\Billing\Service\ServiceTypeEnum;

readonly class CreateClaimsForRegularInvoiceCommand
{
    public function __construct(
        private InvoiceService        $invoiceService,
        private ClaimService          $claimService,
        private ClaimFactory          $claimFactory,
        private AccountService        $accountService,
        private ServiceCatalogService $serviceService,
    )
    {
    }

    public function execute(int $invoiceId): void
    {
        $invoice = $this->invoiceService->getById($invoiceId);
        if ($invoice === null) {
            return;
        }

        $newPeriodServices = $this->serviceService->getByPeriodId($invoice->getPeriodId());

        foreach ($newPeriodServices as $service) {
            if ( ! in_array($service->getType(), ServiceTypeEnum::claimableForInvoice(), true)) {
                continue;
            }

            $size = $service->getType() === ServiceTypeEnum::MEMBERSHIP_FEE
                ? (int) $this->accountService->getById($invoice->getAccountId())?->getSize()
                : 1;

            $claim = $this->claimFactory->makeDefault()
                ->setInvoiceId($invoice->getId())
                ->setServiceId($service->getId())
                ->setTariff($service->getCost())
                ->setCost(BillingDecimal::cost($service->getCost(), $size))
                ->setQuantity($size)
            ;

            $this->claimService->save($claim);
        }
    }
}
