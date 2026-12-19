<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\App\Billing\Allocation\AllocateCommand;
use Core\Contracts\AccountLockInterface;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\BillingDecimal;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\CashRoundingRepositoryInterface;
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
        private BalanceService $balance,
        private ClaimService $claims,
        private InvoiceService $invoices,
        private CashRoundingRepositoryInterface $rounding,
    )
    {
    }

    public function execute(int $accountId, float $amount, array $allocations, int $userId, ?int $invoiceId = null, ?int $cashCents = null, ?string $idempotencyKey = null, ?int $expectedBalance = null): ?int
    {
        if ($amount < 0 || Kopecks::round($amount) !== $amount || ($amount === 0.0 && !$allocations)) {
            throw new ValidationException([], 'Проверьте сумму кассовой операции');
        }

        $sourceKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? 'treasury:' . hash('sha256', trim($idempotencyKey))
            : null;

        return $this->lock->exclusive($accountId, function () use ($accountId, $amount, $allocations, $userId, $invoiceId, $cashCents, $sourceKey, $expectedBalance): ?int {
            if ($sourceKey !== null) {
                $existing = $this->payments->findBySourceKey($sourceKey);
                if ($existing !== null) {
                    if ($existing->getAccountId() !== $accountId || Kopecks::from((float) $existing->getCost()) !== Kopecks::from($amount)) {
                        throw new ValidationException([], 'Операция с таким ключом уже проведена с другими реквизитами');
                    }

                    return $existing->getId();
                }
            }
            if ($expectedBalance !== null && $expectedBalance !== Kopecks::from($this->balance->getBalance($accountId))) {
                throw new ValidationException([], 'Баланс участка изменился. Обновите данные и проверьте платёж');
            }
            if ($invoiceId !== null || $cashCents !== null) {
                if (!$invoiceId || !$cashCents || $allocations || $amount <= 0) {
                    throw new ValidationException([], 'Округление доступно только при полной оплате счёта');
                }
                [$allocations, $parts] = $this->roundedPlan($accountId, $invoiceId, $cashCents, $amount);
            }
            $paymentId = null;
            if ($amount > 0) {
                $data = ['channel' => 'cash', 'actor_id' => $userId];
                if ($sourceKey !== null) {
                    $data['source_key'] = $sourceKey;
                }
                if (isset($parts)) {
                    $data['rounding_cents'] = array_sum($parts);
                    $data['rounding_invoice_id'] = $invoiceId;
                }
                $payment = $this->factory->makeDefault()
                    ->setAccountId($accountId)
                    ->setCost($amount)
                    ->setData($data)
                    ->setVerified(true)
                    ->setModerated(true);
                $paymentId = $this->payments->save($payment)->getId();
            }
            if (isset($parts)) {
                $this->rounding->apply($invoiceId, $paymentId, $userId, $parts);
            }
            foreach ($allocations as $row) {
                $expectedRemaining = isset($row['expected_delta']) && is_numeric($row['expected_delta'])
                    ? (int) $row['expected_delta']
                    : null;
                $this->allocate->execute(
                    (int) ($row['claim_id'] ?? 0),
                    BillingDecimal::input($row['amount'] ?? null, 'allocations'),
                    $userId,
                    $accountId,
                    null,
                    $expectedRemaining,
                );
            }

            return $paymentId;
        });
    }

    private function roundedPlan(int $accountId, int $invoiceId, int $cashCents, float $amount): array
    {
        $invoice = $this->invoices->getById($invoiceId);
        if (!$invoice || $invoice->getAccountId() !== $accountId || $invoice->isLocked()
            || $invoice->getType() === InvoiceTypeEnum::OUTCOME || $invoice->getRoundingPaymentId()) {
            throw new ValidationException([], 'Округление этого счёта недоступно');
        }
        $due = [];
        foreach ($this->claims->getByInvoiceIdSorted($invoiceId) as $claim) {
            $rest = Kopecks::from((float) $claim->getDelta());
            if ($claim->isLocked() || $rest < 0 || $claim->getCashRounding() !== 0.0) {
                throw new ValidationException([], 'Проверьте начисления счёта');
            }
            if ($rest > 0) {
                $due[$claim->getId()] = $rest;
            }
        }
        $balance = Kopecks::from($this->balance->getBalance($accountId));
        $cash = array_sum($due) - $balance;
        $rounded = intdiv($cash + 50, 100) * 100;
        if ($balance < 0 || $cash !== $cashCents || $cash === $rounded || $rounded !== Kopecks::from($amount)
            || array_sum($due) !== Kopecks::from((float) $invoice->getDelta())) {
            throw new ValidationException([], 'Сумма изменилась. Обновите счёт и проверьте платёж');
        }

        // Начинаем с наибольшего остатка. Скидка не может сделать начисление отрицательным.
        ksort($due, SORT_NUMERIC);
        arsort($due, SORT_NUMERIC);
        $change = $rounded - $cash;
        $parts = [];
        $rows = [];
        foreach ($due as $id => $rest) {
            $part = max(-$rest, $change);
            if ($part !== 0) {
                $parts[$id] = $part;
                $change -= $part;
            }
            if ($rest + $part > 0) {
                $rows[] = ['claim_id' => $id, 'amount' => Kopecks::rubles($rest + $part)];
            }
        }

        return [$rows, $parts];
    }
}
