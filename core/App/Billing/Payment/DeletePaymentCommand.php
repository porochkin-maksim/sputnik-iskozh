<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Domains\Billing\Payment\PaymentTransactionService;
use Core\Exceptions\ValidationException;

readonly class DeletePaymentCommand
{
    public function __construct(
        private PaymentTransactionService   $paymentTransactionService,
        private ExportPaymentToODataCommand $odataExportCommand,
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
        $this->paymentTransactionService->assertCanDelete($paymentId);
        $this->odataExportCommand->deleteForPayment($paymentId);

        return $this->paymentTransactionService->delete($paymentId);
    }
}
