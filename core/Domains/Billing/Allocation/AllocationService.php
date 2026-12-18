<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Domains\Billing\Kopecks;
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
        ?array            &$pool = null,
    ): float
    {
        $amount = Kopecks::from((float) $claim->getPayable()) - Kopecks::from($this->getPaid($claim));
        if ($limit !== null) {
            $amount = min($amount, Kopecks::from($limit));
        }

        if ($amount <= 0) {
            return 0.0;
        }

        $pool ??= $this->prepareFifo($payments);
        $allocated = 0;
        $batch = [];
        foreach ($pool as $id => [$payment, $free]) {
            $take = min($amount - $allocated, $free);
            if (isset($batch[$payment->getId()])) {
                throw new ValidationException([], 'Повторное поступление в очереди списаний');
            }
            $batch[$payment->getId()] = $this->prepareAllocation($payment, $claim, Kopecks::rubles($take), $userId, $allocated);
            $allocated += $take;
            if ($free === $take) {
                unset($pool[$id]);
            } else {
                $pool[$id][1] -= $take;
            }
            if ($allocated === $amount) {
                break;
            }
        }

        if ($allocated > 0) {
            $this->allocationRepository->createForClaim(array_values($batch));
            $this->syncPaid($claim);
        }

        return Kopecks::rubles($allocated);
    }

    /** @return array<int, array{PaymentEntity, int}> Свободные копейки в порядке FIFO под блокировкой участка. */
    public function prepareFifo(PaymentCollection $payments): array
    {
        $sorted = self::sorted($payments);
        $ids = array_map(static fn(PaymentEntity $payment) => $payment->getId(), $sorted);
        $used = $this->allocationRepository->getActiveAllocatedSumsByPaymentIds($ids);
        $pool = [];
        foreach ($sorted as $payment) {
            $id = $payment->getId();
            $free = Kopecks::from((float) $payment->getNetCost()) - Kopecks::from($used[$id] ?? 0.0);
            if ($free > 0) {
                $pool[$id] = [$payment, $free];
            }
        }

        return $pool;
    }

    private static function sorted(PaymentCollection $payments): array
    {
        $sorted = $payments->getIterator()->getArrayCopy();
        usort($sorted, static function (PaymentEntity $p1, PaymentEntity $p2) {
            $a = $p1->getPaidAt()?->getTimestamp() ?? PHP_INT_MAX;
            $b = $p2->getPaidAt()?->getTimestamp() ?? PHP_INT_MAX;

            if ($a !== $b) {
                return $a <=> $b;
            }

            return $p1->getId() <=> $p2->getId();
        });

        return $sorted;
    }

    /**
     * @throws ValidationException
     */
    private function store(
        PaymentEntity $payment,
        ClaimEntity   $claim,
        float         $amount,
        ?int          $userId,
        ?AllocationEntity $correction = null,
    ): AllocationEntity
    {
        $allocation = $this->prepareAllocation($payment, $claim, $amount, $userId, 0);
        if ($correction?->getGroupId() && $correction->getReason()) {
            $allocation->withCorrection($correction->getReason(), $correction->getGroupId());
        }

        return $this->allocationRepository->create($allocation);
    }

    private function prepareAllocation(
        PaymentEntity $payment,
        ClaimEntity   $claim,
        float         $amount,
        ?int          $userId,
        int           $pendingKopecks,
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
        if ($invoice?->isLocked()) {
            throw new ValidationException([], 'Счёт заблокирован');
        }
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

        $paymentFree = self::money((float) $payment->getNetCost() - $this->allocationRepository->getActiveAllocatedSumByPaymentId($payment->getId()));

        if ($amount > $paymentFree) {
            throw new ValidationException([], 'Недостаточно свободных средств на поступлении');
        }

        $claimRemaining = self::money((float) $claim->getPayable() - $this->allocationRepository->getActiveAllocatedSumByClaimId($claim->getId()));

        if (Kopecks::from($amount) + $pendingKopecks > Kopecks::from($claimRemaining)) {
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

        return $allocation;
    }

    /**
     * @throws ValidationException
     */
    public function reallocate(
        AllocationEntity $original,
        PaymentEntity $payment,
        ClaimEntity $target,
        string $reason,
        int $userId,
    ): AllocationEntity
    {
        if ($original->getPaymentId() !== $payment->getId() || $original->getClaimId() === $target->getId()
            || trim($reason) === '' || mb_strlen($reason) > 255) {
            throw new ValidationException([], 'Укажите другое начисление и причину перераспределения');
        }
        $original->withCorrection(trim($reason), bin2hex(random_bytes(16)));
        $this->reverse($original, $userId);
        $result = $this->store($payment, $target, (float) $original->getAmount(), $userId, $original);
        $this->syncPaid($target);

        return $result;
    }

    /** Освобождаем последние списания, частично сохранённая сумма остаётся на исходном платеже. */
    public function releaseExcess(ClaimEntity $claim, PaymentCollection $payments): void
    {
        $excess = Kopecks::from($this->getPaid($claim)) - Kopecks::from((float) $claim->getPayable());
        if ($excess <= 0) {
            return;
        }
        $sources = [];
        foreach ($payments as $payment) {
            $sources[$payment->getId()] = $payment;
        }
        $group = bin2hex(random_bytes(16));
        $active = $this->allocationRepository->getActiveByClaimId($claim->getId());
        foreach (array_reverse($active->getIterator()->getArrayCopy()) as $row) {
            $row->withCorrection('Уменьшение начисления', $group);
            $this->reverse($row);
            $excess -= Kopecks::from((float) $row->getAmount());
            if ($excess < 0) {
                $source = $sources[$row->getPaymentId()] ?? throw new ValidationException([], 'Не найден платёж');
                $this->store($source, $claim, Kopecks::rubles(-$excess), null, $row);
            }
            if ($excess <= 0) {
                break;
            }
        }
        if ($excess > 0) {
            throw new ValidationException([], 'Не удалось освободить переплату');
        }
        $this->syncPaid($claim);
    }

    public function reverse(AllocationEntity $allocation, ?int $userId = null): AllocationEntity
    {
        // блокировка — факт начисления (период закрыт), у списания своей копии нет
        $claim = $this->claimService->getById($allocation->getClaimId());
        if (!$claim || $claim->isLocked() || $this->resolveInvoice($claim)?->isLocked()) {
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

        if ($claim->isLocked() || $this->resolveInvoice($claim)?->isLocked()) {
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

        $sorted = self::sorted($payments);
        $remaining = self::money($claimFreeAmount);
        $result    = new AllocationCollection();
        $accountId = $this->resolveInvoice($claim)?->getAccountId();

        foreach ($sorted as $payment) {
            if ($remaining <= 0) {
                break;
            }

            $free = self::money($paymentFreeAmounts[$payment->getId()] ?? 0.0);

            if ($free <= 0) {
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
        return Kopecks::round($value);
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
