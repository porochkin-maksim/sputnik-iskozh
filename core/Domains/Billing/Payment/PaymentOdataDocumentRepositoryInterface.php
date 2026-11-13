<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Carbon\Carbon;

interface PaymentOdataDocumentRepositoryInterface
{
    /**
     * Платежи, документы которых нужно синхронизировать с 1С:
     * невыгруженные/с ошибкой и документы, чья транзакция удалена.
     *
     * @return int[]
     */
    public function getPaymentIdsToSync(?Carbon $from = null): array;

    public function save(PaymentOdataDocumentEntity $entity): void;

    public function delete(PaymentOdataDocumentEntity $entity): void;

    /** @return PaymentOdataDocumentEntity[] */
    public function getByPaymentId(int $paymentId): array;

    public function getById(int $id): ?PaymentOdataDocumentEntity;

    public function getErrorCount(): int;

    public function createForPayment(int $paymentId, string $basis, float $cost): PaymentOdataDocumentEntity;

    public function createForTransaction(int $paymentId, int $transactionId, string $basis, float $cost): PaymentOdataDocumentEntity;
}
