<?php declare(strict_types=1);

namespace App\Http\Resources\Admin\Payments;

use App\Http\Resources\AbstractResource;
use App\Http\Resources\Admin\AccountResource;
use App\Http\Resources\Admin\Invoices\InvoiceResource;
use App\Http\Resources\Shared\Files\FileResource;
use App\Http\Resources\Shared\ResourseList;
use App\Support\HistoryChangesRoute;
use Carbon\Carbon;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Billing\Acquiring\Enums\StatusEnum;
use Core\Domains\Billing\Acquiring\Models\AcquiringSearcher;
use Core\Domains\Billing\Acquiring\Services\AcquiringService;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;
use Core\Domains\HistoryChanges\HistoryType;
use Core\Domains\Option\Enums\OptionEnum;
use Core\Domains\Option\Models\DataDTO\OdataExportFrom;
use Core\Domains\Option\OptionService;
use lc;

readonly class PaymentResource extends AbstractResource
{
    public function __construct(
        private PaymentEntity $payment,
    )
    {
    }

    public function jsonSerialize(): array
    {
        $access = lc::roleDecorator();

        $period = $this->payment->getInvoice()?->getPeriod();

        $hasAcquiring = false;
        if ($this->payment->getId()) {
            $hasAcquiring = app(AcquiringService::class)
                ->search(new AcquiringSearcher()
                    ->setPaymentId($this->payment->getId())
                    ->setStatus(StatusEnum::PAID),
                )
                ->getItems()
                ->first()?->getId();
        }

        $allocated = $this->payment->getAllocatedSum();
        $isLocked  = $this->payment->isLocked();

        $odataDocs        = $this->payment->getId()
            ? app(PaymentOdataDocumentRepositoryInterface::class)->getByPaymentId($this->payment->getId())
            : [];
        $odataExported    = $odataDocs !== [] && count($odataDocs) === count(array_filter(
                $odataDocs,
                static fn($d) => $d->getOdataStatus() === PaymentExportStatusEnum::EXPORTED,
            ));
        $canExportToOData = $this->resolveCanExportToOData($odataDocs, $odataExported);
        $odataError       = $this->resolveOdataError($odataDocs);

        return [
            'id'               => $this->payment->getId(),
            'name'             => $this->payment->getName(),
            'cost'             => $this->payment->getCost(),
            'comment'          => $this->payment->getComment(),
            'isVerified'       => $this->payment->isVerified(),
            'isLocked'         => $isLocked,
            'odataExported'    => $odataExported,
            'canExportToOData' => $canExportToOData,
            'odataError'       => $odataError,
            'files'            => $this->payment->getFiles() ? new ResourseList($this->payment->getFiles(), FileResource::class) : [],
            'created'          => $this->formatDateTimeForRender($this->payment->getCreatedAt()),
            'paid'             => $this->formatDateForRender($this->payment->getPaidAt()),
            'invoiceId'        => $this->payment->getInvoiceId(),
            'accountNumber'    => $this->payment->getAccountNumber(),
            'accountId'        => $this->payment->getAccountId(),
            'account'          => $this->payment->getAccount() ? new AccountResource($this->payment->getAccount()) : null,
            'invoice'          => $this->payment->getInvoice() ? new InvoiceResource($this->payment->getInvoice()) : null,
            'actions'          => [
                'view' => $access->can(PermissionEnum::PAYMENTS_VIEW),
                'edit' => $access->can(PermissionEnum::PAYMENTS_EDIT) && ! $period?->isClosed() && ! $hasAcquiring && ! $isLocked,
                'drop' => $access->can(PermissionEnum::PAYMENTS_DROP) && ! $period?->isClosed() && ! $hasAcquiring && ! $isLocked,
            ],
            'debited'          => $this->payment->getDebited(),
            'allocated'        => $allocated,
            'unallocated'      => $this->payment->getUnallocatedSum(),
            'historyUrl'       => $this->payment->getId()
                ? HistoryChangesRoute::make(
                    referenceType: HistoryType::PAYMENT,
                    referenceId: $this->payment?->getId(),
                ) : null,
        ];
    }

    /**
     * @param \Core\Domains\Billing\Payment\PaymentOdataDocumentEntity[] $odataDocs
     */
    private function resolveOdataError(array $odataDocs): ?string
    {
        foreach ($odataDocs as $doc) {
            if ($doc->getOdataStatus() === PaymentExportStatusEnum::ERROR && $doc->getOdataError()) {
                return $doc->getOdataError();
            }
        }

        return null;
    }

    /**
     * @param \Core\Domains\Billing\Payment\PaymentOdataDocumentEntity[] $odataDocs
     */
    private function resolveCanExportToOData(array $odataDocs, bool $odataExported): bool
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT) || ! $this->payment->isVerified() || $odataExported) {
            return false;
        }

        $option = app(OptionService::class)->getById(OptionEnum::ODATA_EXPORT_FROM->value);
        $data   = $option?->getData();
        $date   = $data instanceof OdataExportFrom ? $data->getDate() : null;

        if ($date !== null && $this->payment->getPaidAt()?->lt(Carbon::parse($date)->startOfDay())) {
            return false;
        }

        return true;
    }
}
