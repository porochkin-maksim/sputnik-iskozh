<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\PaymentRepositoryInterface;
use Core\Exceptions\ValidationException;

readonly class RecordPaymentDebitCommand
{
    public function __construct(
        private AccountLockInterface $lock,
        private PaymentRepositoryInterface $payments,
        private BalanceService $balance,
        private \Core\Domains\Billing\Payment\CashRoundingRepositoryInterface $rounding,
    )
    {
    }

    /** Регистрация уже выполненного возврата либо полной отмены ошибочного поступления. */
    public function execute(int $id, string $kind, float $amount, string $reference, string $reason, int $userId): void
    {
        $accountId = $this->payments->getById($id)?->getAccountId();
        if (!$accountId || !in_array($kind, ['refund', 'cancellation'], true)
            || $amount <= 0 || Kopecks::round($amount) !== $amount || trim($reference) === ''
            || trim($reason) === '' || mb_strlen($reason) > 255) {
            throw new ValidationException([], 'Проверьте платёж, вид операции, сумму, документ и причину');
        }
        $this->lock->exclusive($accountId, function () use ($id, $kind, $amount, $reference, $reason, $userId, $accountId): void {
            $payment = $this->payments->getById($id);
            if (!$payment?->isVerified() || $payment->isLocked() || $payment->getAccountId() !== $accountId
                || ($kind === 'cancellation' && $amount !== $payment->getCost())
                || Kopecks::from($amount) > Kopecks::from($this->balance->getFreeAmount($id))) {
                throw new ValidationException([], 'Операция недоступна. Сначала проверьте статус и сторнируйте необходимые списания');
            }
            if ($kind === 'cancellation') {
                $this->rounding->reverse($id, $userId, trim($reason));
            }
            $this->payments->recordDebit($id, $kind, $amount, trim($reference), trim($reason), $userId);
        });
    }
}
