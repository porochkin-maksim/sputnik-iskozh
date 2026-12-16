<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\App\Billing\Allocation\AllocateCommand;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class TreasuryPaymentCommand
{
    public function __construct(
        private AccountLockInterface $lock,
        private PaymentFactory $factory,
        private PaymentService $payments,
        private AllocateCommand $allocate,
    )
    {
    }

    public function execute(int $accountId, float $amount, array $allocations, int $userId): ?int
    {
        if ($amount < 0 || Kopecks::round($amount) !== $amount || ($amount === 0.0 && !$allocations)) {
            throw new ValidationException([], 'Проверьте сумму кассовой операции');
        }

        return $this->lock->exclusive($accountId, function () use ($accountId, $amount, $allocations, $userId): ?int {
            $paymentId = null;
            if ($amount > 0) {
                $payment = $this->factory->makeDefault()
                    ->setAccountId($accountId)
                    ->setCost($amount)
                    ->setData(['channel' => 'cash', 'actor_id' => $userId])
                    ->setVerified(true)
                    ->setModerated(true);
                $paymentId = $this->payments->save($payment)->getId();
            }
            foreach ($allocations as $row) {
                $this->allocate->execute((int) ($row['claim_id'] ?? 0), (float) ($row['amount'] ?? 0), $userId, $accountId);
            }

            return $paymentId;
        });
    }
}
