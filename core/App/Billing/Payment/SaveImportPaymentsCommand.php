<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Carbon\Carbon;
use Core\Exceptions\ValidationException;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentService;

readonly class SaveImportPaymentsCommand
{
    public function __construct(
        private PaymentFactory            $paymentFactory,
        private PaymentService            $paymentService,
        private InvoiceService            $invoiceService,
        private RecalcClaimsPaidCommand   $recalcClaimsPaidCommand,
    )
    {
    }

    public function execute(SaveImportPaymentsInput $input): void
    {
        $recalcInvoiceIds = [];
        $processedAccount = [];

        foreach ($input->paymentsData as $paymentData) {
            $invoiceId = $paymentData->invoiceId;
            $cost      = $paymentData->amount;

            if ($invoiceId <= 0 || $cost <= 0) {
                continue;
            }

            if (\Core\Domains\Billing\Kopecks::round($cost) !== $cost) {
                throw new ValidationException([], 'Сумма содержит доли копейки');
            }
            $invoice = $this->invoiceService->getById($invoiceId);
            if (!$invoice?->getAccountId() || $invoice->isLocked()
                || ($paymentData->accountId !== null && $paymentData->accountId !== $invoice->getAccountId())) {
                throw new ValidationException([], 'Проверьте участок и доступность счёта #' . $invoiceId);
            }

            $bank = $paymentData->acquiringId !== null || $paymentData->source !== null || $paymentData->bankAccount !== null || $paymentData->operationId !== null;
            $key = null;
            if ($bank) {
                $parts = array_map('trim', [$paymentData->source ?? '', $paymentData->bankAccount ?? '', $paymentData->operationId ?? '']);
                if (in_array('', $parts, true) || !$paymentData->paidAt) {
                    throw new ValidationException([], 'Банковской операции нужны источник, счёт, номер и дата');
                }
                $key = 'bank:' . hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
            }

            $payment = $this->paymentFactory->makeDefault()
                ->setInvoiceId($invoiceId)
                ->setAccountId($invoice->getAccountId())
                ->setCost($cost)
                ->setVerified($bank)
                ->setModerated($bank)
                ->setName($paymentData->name ?? 'Импортированный платёж')
            ;

            if ($paymentData->paidAt !== null) {
                $date = Carbon::createFromFormat('!Y-m-d', $paymentData->paidAt);
                if (!$date || $date->toDateString() !== $paymentData->paidAt) {
                    throw new ValidationException([], 'Некорректная дата платежа');
                }
                $payment->setPaidAt($date);
            }
            $payment->setData([
                'source_key' => $key,
                'channel' => $bank ? 'bank' : 'import_review',
                'import' => true,
                'acquiring_id' => $paymentData->acquiringId,
            ]);
            $this->paymentService->save($payment);
            if (!$bank) {
                continue;
            }

            $recalcInvoiceIds[$invoiceId] = $invoiceId;
        }

        foreach ($recalcInvoiceIds as $invoiceId) {
            $invoice = $this->invoiceService->getById($invoiceId);
            if ($invoice && ! isset($processedAccount[$invoice->getAccountId()])) {
                $processedAccount[$invoice->getAccountId()] = true;
            }

            $this->recalcClaimsPaidCommand->execute($invoiceId);
        }

        foreach ($processedAccount as $accountId => $_) {
            $this->recalcClaimsPaidCommand->executeForAccount((int) $accountId);
        }
    }
}
