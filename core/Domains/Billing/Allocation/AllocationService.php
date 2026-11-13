<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Billing\Payment\PaymentCollection;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Exceptions\ValidationException;

readonly class AllocationService
{
    private const float KOPECK = 0.01;

    public function __construct(
        private AllocationRepositoryInterface $allocationRepository,
        private ClaimService                  $claimService,
    )
    {
    }

    /**
     * @throws ValidationException
     */
    public function allocate(
        PaymentEntity         $payment,
        ClaimEntity           $claim,
        float                 $amount,
        ?int                  $userId = null,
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

        $paymentAccountId = $payment->getAccountId();
        $claimAccountId   = $claim->getInvoice()?->getAccountId();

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
        if ($this->claimService->getById($allocation->getClaimId())?->isLocked()) {
            throw new ValidationException([], 'Период начисления закрыт, сторно невозможно');
        }

        return $this->allocationRepository->markReversed($allocation->reverse($userId, Carbon::now()));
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
        $accountId = $claim->getInvoice()?->getAccountId();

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
