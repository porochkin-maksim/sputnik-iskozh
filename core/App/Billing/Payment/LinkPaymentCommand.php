<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\App\Billing\Payment\Validator\LinkPaymentValidator;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;

readonly class LinkPaymentCommand
{
    public function __construct(
        private PaymentService                $paymentService,
        private PaymentFactory                $paymentFactory,
        private AllocationRepositoryInterface $allocationRepository,
        private LinkPaymentValidator          $validator,
    )
    {
    }

    /**
     * @throws ValidationException
     */
    public function execute(
        ?int    $id,
        ?string $name,
        ?float  $cost,
        ?string $comment,
        ?int    $accountId,
        ?bool   $verified = null,
    ): ?PaymentEntity
    {
        $this->validator->validate($cost, $accountId);

        $payment = $id ? $this->paymentService->getById($id) : $this->paymentFactory->makeDefault();
        if ($payment === null) {
            return null;
        }

        $this->assertAllocationsStayCovered($payment, $cost, $accountId);

        // После подтверждения статус не меняем
        if ($verified === null || $payment->isVerified()) {
            $verified = $payment->isVerified();
        }

        $payment
            ->setVerified($verified)
            ->setModerated(true)
            ->setName($name)
            ->setCost($cost)
            ->setComment($comment)
            ->setAccountId($accountId)
            ->setInvoiceId(null)
        ;

        return $this->paymentService->save($payment);
    }

    /**
     * Поступление со списаниями нельзя уменьшить ниже уже списанного и нельзя перенести на другой лицевой счёт.
     *
     * @throws ValidationException
     */
    private function assertAllocationsStayCovered(PaymentEntity $payment, ?float $cost, ?int $accountId): void
    {
        if ($payment->getId() === null) {
            return;
        }

        $allocated = $this->allocationRepository->getActiveAllocatedSumByPaymentId($payment->getId());
        if ($allocated <= 0) {
            return;
        }

        if (round((float) $cost, 2) < round($allocated, 2)) {
            throw new ValidationException([], 'Сумма платежа не может быть меньше уже списанного с него');
        }

        if ($payment->getAccountId() !== $accountId) {
            throw new ValidationException([], 'Нельзя сменить участок платежа, по которому есть списания');
        }
    }
}
