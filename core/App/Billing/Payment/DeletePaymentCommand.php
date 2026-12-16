<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class DeletePaymentCommand
{
    public function __construct(
        private AllocationRepositoryInterface $allocationRepository,
        private PaymentService               $paymentService,
        private InvoiceService               $invoiceService,
        private ExportPaymentToODataCommand  $odataExportCommand,
    )
    {
    }

    /**
     * Порядок важен: сначала проверки, затем удаление из 1С, затем удаление платежа.
     * Если 1С не удалось очистить, платёж остаётся — иначе документ в 1С потеряется.
     *
     * @throws ValidationException
     */
    public function execute(int $paymentId): bool
    {
        if ($this->allocationRepository->hasActiveByPaymentId($paymentId)) {
            throw new ValidationException([], 'Нельзя удалить платёж - по нему есть распределение по услугам');
        }

        $this->odataExportCommand->deleteForPayment($paymentId);

        $invoiceId = $this->paymentService->getById($paymentId)?->getInvoiceId();

        $result = $this->paymentService->deleteById($paymentId);

        if ($result && $invoiceId) {
            $this->invoiceService->recalcInvoice($invoiceId, true, false);
        }

        return $result;
    }
}
