<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Billing\Payment\PaymentCollection;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Exceptions\ValidationException;

readonly class AllocationService
{
    private const float KOPECK = 0.01;

    public function __construct(
        private AllocationRepositoryInterface $allocationRepository,
        private ClaimService                  $claimService,
        private InvoiceService                $invoiceService,
    )
    {
    }

    /**
     * Списание из одного поступления на одно начисление.
     *
     * @throws ValidationException
     */
    public function allocate(
        PaymentEntity         $payment,
        ClaimEntity           $claim,
        float                 $amount,
        ?int                  $userId = null,
    ): AllocationEntity
    {
        $allocation = $this->store($payment, $claim, $amount, $userId);
        $this->syncPaid($claim);

        return $allocation;
    }

    /**
     * Гасит начисление из свободных остатков поступлений по FIFO.
     * Без лимита — на весь непогашенный остаток начисления. Возвращает списанную сумму.
     *
     * @throws ValidationException
     */
    public function allocateFifo(
        ClaimEntity       $claim,
        PaymentCollection $payments,
        ?float            $limit = null,
        ?int              $userId = null,
    ): float
    {
        $amount = self::money((float) $claim->getCost() - $this->allocationRepository->getActiveAllocatedSumByClaimId($claim->getId()));
        if ($limit !== null) {
            $amount = min($amount, self::money($limit));
        }

        if ($amount < self::KOPECK) {
            return 0.0;
        }

        $paymentsById = [];
        $freeAmounts  = [];
        foreach ($payments as $payment) {
            $paymentsById[$payment->getId()] = $payment;
            $freeAmounts[$payment->getId()]  = (float) $payment->getCost()
                - $this->allocationRepository->getActiveAllocatedSumByPaymentId($payment->getId());
        }

        $allocated = 0.0;
        foreach ($this->planFifo($claim, $amount, $payments, $freeAmounts) as $planned) {
            $this->store($paymentsById[$planned->getPaymentId()], $claim, (float) $planned->getAmount(), $userId);
            $allocated = self::money($allocated + (float) $planned->getAmount());
        }

        if ($allocated > 0) {
            $this->syncPaid($claim);
        }

        return $allocated;
    }

    /**
     * @throws ValidationException
     */
    private function store(
        PaymentEntity $payment,
        ClaimEntity   $claim,
        float         $amount,
        ?int          $userId,
    ): AllocationEntity
    {
        $amount = self::money($amount);
        if ($amount <= 0) {
            throw new ValidationException([], 'Сумма списания должна быть положительной');
        }

        $serviceId = self::resolveServiceId($claim);

        if ($claim->isLocked()) {
            throw new ValidationException([], 'Период начисления закрыт, списание невозможно');
        }

        if ( ! $payment->isVerified()) {
            throw new ValidationException([], 'Поступление не подтверждено');
        }

        $invoice = $this->resolveInvoice($claim);
        if ($invoice?->getType() === InvoiceTypeEnum::OUTCOME) {
            throw new ValidationException([], 'Расходный счёт не оплачивается списаниями');
        }

        $paymentAccountId = $payment->getAccountId();
        $claimAccountId   = $invoice?->getAccountId();

        if ($paymentAccountId === null || $claimAccountId === null) {
            throw new ValidationException([], 'Не удалось определить лицевой счёт');
        }

        if ($paymentAccountId !== $claimAccountId) {
            throw new ValidationException([], 'Поступление и начисление на разных лицевых счетах');
        }

        $paymentFree = self::money((float) $payment->getCost() - $this->allocationRepository->getActiveAllocatedSumByPaymentId($payment->getId()));

        if ($amount > $paymentFree) {
            throw new ValidationException([], 'Недостаточно свободных средств на поступлении');
        }

        $claimRemaining = self::money((float) $claim->getCost() - $this->allocationRepository->getActiveAllocatedSumByClaimId($claim->getId()));

        if ($amount > $claimRemaining) {
            throw new ValidationException([], 'Сумма списания превышает остаток по начислению');
        }

        $allocation = new AllocationEntity()
            ->setPaymentId($payment->getId())
            ->setClaimId($claim->getId())
            ->setClaimName($claim->getName())
            ->setAccountId($paymentAccountId)
            ->setAmount($amount)
            ->setServiceId($serviceId)
            ->setCreatedBy($userId);

        return $this->allocationRepository->create($allocation);
    }

    /**
     * @throws ValidationException
     */
    public function reverse(AllocationEntity $allocation, ?int $userId = null): AllocationEntity
    {
        // блокировка — факт начисления (период закрыт), у списания своей копии нет
        $claim = $this->claimService->getById($allocation->getClaimId());
        if ($claim?->isLocked()) {
            throw new ValidationException([], 'Период начисления закрыт, сторно невозможно');
        }

        $reversed = $this->allocationRepository->markReversed($allocation->reverse($userId, Carbon::now()));

        if ($claim !== null) {
            $this->syncPaid($claim);
        }

        return $reversed;
    }

    /**
     * Сторнирует все действующие списания начисления. Возвращает сумму, вернувшуюся на баланс.
     *
     * @throws ValidationException
     */
    public function reverseByClaim(ClaimEntity $claim, ?int $userId = null): float
    {
        $allocations = $this->allocationRepository->getActiveByClaimId($claim->getId());

        if ($allocations->isNotEmpty() && $claim->isLocked()) {
            throw new ValidationException([], 'Период начисления закрыт, сторно невозможно');
        }

        $reversed = 0.0;
        $now      = Carbon::now();
        foreach ($allocations as $allocation) {
            $this->allocationRepository->markReversed($allocation->reverse($userId, $now));
            $reversed = self::money($reversed + (float) $allocation->getAmount());
        }

        $this->syncPaid($claim);

        return $reversed;
    }

    /**
     * Сумма действующих списаний на начисление — то, чему должен быть равен `claim.paid`.
     */
    public function getPaid(ClaimEntity $claim): float
    {
        return self::money($this->allocationRepository->getActiveAllocatedSumByClaimId($claim->getId()));
    }

    /**
     * @param array<int, float> $paymentFreeAmounts
     *
     * @throws ValidationException
     */
    public function planFifo(
        ClaimEntity           $claim,
        float                 $claimFreeAmount,
        PaymentCollection     $payments,
        array                 $paymentFreeAmounts,
    ): AllocationCollection
    {
        $serviceId = self::resolveServiceId($claim);

        $sorted = $payments->getIterator()->getArrayCopy();
        usort($sorted, static function (PaymentEntity $p1, PaymentEntity $p2) {
            $a = $p1->getPaidAt()?->getTimestamp() ?? PHP_INT_MAX;
            $b = $p2->getPaidAt()?->getTimestamp() ?? PHP_INT_MAX;

            if ($a !== $b) {
                return $a <=> $b;
            }

            return $p1->getId() <=> $p2->getId();
        });

        $remaining = self::money($claimFreeAmount);
        $result    = new AllocationCollection();
        $accountId = $this->resolveInvoice($claim)?->getAccountId();

        foreach ($sorted as $payment) {
            if ($remaining < self::KOPECK) {
                break;
            }

            $free = self::money($paymentFreeAmounts[$payment->getId()] ?? 0.0);

            if ($free < self::KOPECK) {
                continue;
            }

            $toAllocate = min($remaining, $free);

            $allocation = new AllocationEntity()
                ->setPaymentId($payment->getId())
                ->setClaimId($claim->getId())
                ->setClaimName($claim->getName())
                ->setAccountId($accountId)
                ->setAmount($toAllocate)
                ->setServiceId($serviceId);

            $result->add($allocation);
            $remaining = self::money($remaining - $toAllocate);
        }

        return $result;
    }

    /**
     * Единственное место, где считаются `claim.paid` и `invoice.paid`: сумма действующих списаний.
     */
    private function syncPaid(ClaimEntity $claim): void
    {
        $claim->setPaid($this->getPaid($claim));
        $this->claimService->save($claim);

        $invoice = $this->invoiceService->getById($claim->getInvoiceId());
        if ($invoice === null) {
            return;
        }

        $paid = $this->claimService->getPaidSumByInvoiceId($invoice->getId());

        $this->invoiceService->save($invoice->setPaid(self::money($paid)));
    }

    private function resolveInvoice(ClaimEntity $claim): ?InvoiceEntity
    {
        return $claim->getInvoice() ?? $this->invoiceService->getById($claim->getInvoiceId());
    }

    /** Деньги считаются в копейках: единственное место округления для списаний. */
    private static function money(float $value): float
    {
        return round($value, 2);
    }

    /**
     * Списание всегда на начисление конкретной услуги: по ней определяются тип и основание 1С.
     *
     * @throws ValidationException
     */
    private static function resolveServiceId(ClaimEntity $claim): int
    {
        $serviceId = $claim->getEffectiveServiceId();

        if ($serviceId === null) {
            throw new ValidationException([], 'У начисления не указана услуга, списание невозможно');
        }

        return $serviceId;
    }
}
