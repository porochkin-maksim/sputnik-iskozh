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
        private \Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface $documents,
    )
    {
    }

    /**
     * @throws ValidationException
     */
    public function execute(int $paymentId): bool
    {
        if ($this->allocationRepository->hasActiveByPaymentId($paymentId)) {
            throw new ValidationException([], 'Нельзя удалить платёж - по нему есть распределение по услугам');
        }

        $payment = $this->paymentService->getById($paymentId);
        if (!$payment) {
            return false;
        }
        if ($payment->isVerified() || $this->documents->getByPaymentId($paymentId)) {
            throw new ValidationException([], 'Подтверждённые и выгруженные платежи нельзя удалять');
        }

        $invoiceId = $payment->getInvoiceId();

        $result = $this->paymentService->deleteById($paymentId);

        if ($result && $invoiceId) {
            $this->invoiceService->recalcInvoice($invoiceId, true, false);
        }

        return $result;
    }
}
