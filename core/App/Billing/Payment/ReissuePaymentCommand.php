<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\App\Billing\Allocation\AllocateAllCommand;
use Core\Contracts\DbServiceInterface;
use Core\Domains\Billing\Payment\PaymentRepositoryInterface;
use Core\Exceptions\ValidationException;

final readonly class ReissuePaymentCommand
{
    public function __construct(
        private PaymentRepositoryInterface $payments,
        private DbServiceInterface $db,
        private AllocateAllCommand $allocate,
    )
    {
    }

    public function execute(int $id, int $invoiceId, string $number, string $reason, int $actor, ?int $expectedFree = null, ?int $expectedCost = null): void
    {
        if (trim($number) === '' || trim($reason) === '' || mb_strlen($reason) > 255) {
            throw new ValidationException([], 'Укажите участок и причину исправления');
        }
        $this->db->transaction(function () use ($id, $invoiceId, $number, $reason, $actor, $expectedFree, $expectedCost): void {
            $accountId = $this->payments->reissue($id, $invoiceId, trim($number), trim($reason), $actor, $expectedFree, $expectedCost);
            $this->allocate->execute($accountId, $actor);
        });
    }
}
