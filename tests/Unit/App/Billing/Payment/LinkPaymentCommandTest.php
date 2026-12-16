<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use Core\App\Billing\Payment\LinkPaymentCommand;
use Core\App\Billing\Payment\Validator\LinkPaymentValidator;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;
use Tests\TestCase;

class LinkPaymentCommandTest extends TestCase
{
    private PaymentService                $paymentService;
    private PaymentFactory                $paymentFactory;
    private AllocationRepositoryInterface $allocationRepository;
    private LinkPaymentValidator          $validator;
    private LinkPaymentCommand            $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService       = $this->createMock(PaymentService::class);
        $this->paymentFactory       = $this->createMock(PaymentFactory::class);
        $this->allocationRepository = $this->createMock(AllocationRepositoryInterface::class);
        $this->validator            = $this->createMock(LinkPaymentValidator::class);

        $this->command = new LinkPaymentCommand(
            $this->paymentService,
            $this->paymentFactory,
            $this->allocationRepository,
            $this->validator,
        );
    }

    public function test_execute_returns_null_when_payment_not_found(): void
    {
        $this->validator->expects($this->once())->method('validate');

        $this->paymentService->method('getById')->with(999)->willReturn(null);
        $this->paymentService->expects($this->never())->method('save');

        $result = $this->command->execute(999, 'Test', 1000.0, 'comment', 10);

        $this->assertNull($result);
    }

    public function test_execute_throws_on_validation_error(): void
    {
        $this->validator->expects($this->once())
            ->method('validate')
            ->willThrowException(new ValidationException(['cost' => ['error']]))
        ;

        $this->expectException(ValidationException::class);

        $this->command->execute(1, 'Test', null, 'comment', null);
    }

    public function test_execute_saves_new_payment_on_account_balance(): void
    {
        $this->paymentFactory->method('makeDefault')->willReturn(new PaymentEntity());
        $this->paymentService->expects($this->once())->method('save')->willReturnArgument(0);

        $payment = $this->command->execute(null, 'Test', 1000.0, 'comment', 10, true);

        $this->assertSame(1000.0, $payment->getCost());
        $this->assertSame(10, $payment->getAccountId());
        $this->assertTrue($payment->isVerified());
        $this->assertNull($payment->getInvoiceId());
    }

    public function test_execute_rejects_cost_below_allocated_sum(): void
    {
        $this->paymentService->method('getById')->willReturn($this->makeSavedPayment());
        $this->allocationRepository->method('getActiveAllocatedSumByPaymentId')->with(5)->willReturn(700.0);
        $this->paymentService->expects($this->never())->method('save');

        $this->expectException(ValidationException::class);

        $this->command->execute(5, 'Test', 699.99, 'comment', 10);
    }

    public function test_execute_rejects_account_change_of_allocated_payment(): void
    {
        $this->paymentService->method('getById')->willReturn($this->makeSavedPayment());
        $this->allocationRepository->method('getActiveAllocatedSumByPaymentId')->willReturn(700.0);
        $this->paymentService->expects($this->never())->method('save');

        $this->expectException(ValidationException::class);

        $this->command->execute(5, 'Test', 1000.0, 'comment', 11);
    }

    public function test_execute_allows_cost_not_below_allocated_sum(): void
    {
        $this->paymentService->method('getById')->willReturn($this->makeSavedPayment());
        $this->allocationRepository->method('getActiveAllocatedSumByPaymentId')->willReturn(700.0);
        $this->paymentService->expects($this->once())->method('save')->willReturnArgument(0);

        $payment = $this->command->execute(5, 'Test', 700.0, 'comment', 10);

        $this->assertSame(700.0, $payment->getCost());
    }

    private function makeSavedPayment(): PaymentEntity
    {
        return new PaymentEntity()->setId(5)->setAccountId(10)->setCost(1000.0)->setVerified(true);
    }
}
