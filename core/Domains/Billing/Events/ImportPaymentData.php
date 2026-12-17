<?php declare(strict_types=1);

namespace Core\Domains\Billing\Events;

use Core\Domains\Billing\BillingDecimal;

readonly class ImportPaymentData
{
    public function __construct(
        public int     $invoiceId,
        public float   $amount,
        public ?int    $accountId = null,
        public ?string $name      = null,
        public ?string $source = null,
        public ?string $bankAccount = null,
        public ?string $operationId = null,
        public ?string $paidAt = null,
        public ?int $acquiringId = null,
    )
    {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            invoiceId: (int) ($data['invoice_id'] ?? 0),
            amount   : BillingDecimal::input($data['amount'] ?? null, 'amount'),
            accountId: isset($data['account_id']) ? (int) $data['account_id'] : null,
            name     : $data['name'] ?? null,
            source: $data['source'] ?? null,
            bankAccount: $data['bank_account'] ?? null,
            operationId: $data['operation_id'] ?? null,
            paidAt: $data['paid_at'] ?? null,
            acquiringId: isset($data['acquiring_id']) ? (int) $data['acquiring_id'] : null,
        );
    }
}
