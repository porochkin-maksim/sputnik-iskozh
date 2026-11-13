<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use Core\App\Billing\Payment\LinkPaymentCommand;
use Core\App\Billing\Payment\Validator\LinkPaymentValidator;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Payment\PaymentTransactionService;
use Core\Exceptions\ValidationException;
use Tests\TestCase;

class LinkPaymentCommandTest extends TestCase
{
    private PaymentService            $paymentService;
    private PaymentFactory            $paymentFactory;
    private PaymentTransactionService $paymentTransactionService;
    private InvoiceService            $invoiceService;
    private LinkPaymentValidator      $validator;
    private LinkPaymentCommand        $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService            = $this->createMock(PaymentService::class);
        $this->paymentFactory            = $this->createMock(PaymentFactory::class);
        $this->paymentTransactionService = $this->createMock(PaymentTransactionService::class);
        $this->invoiceService            = $this->createMock(InvoiceService::class);
        $this->validator                 = $this->createMock(LinkPaymentValidator::class);

        $this->command = new LinkPaymentCommand(
            $this->paymentService,
            $this->paymentFactory,
            $this->paymentTransactionService,
            $this->invoiceService,
            $this->validator,
        );
    }

    private function expectSaveWithTransaction(): void
    {
        $this->paymentTransactionService->expects($this->once())
            ->method('saveWithTransaction')
            ->willReturnArgument(0)
        ;
    }

    public function test_execute_returns_null_when_payment_not_found(): void
    {
        $this->validator->expects($this->once())->method('validate');

        $this->paymentService->expects($this->exactly(2))
            ->method('getById')
            ->with(999)
            ->willReturn(null)
        ;

        $this->paymentService->expects($this->never())->method('save');
        $this->paymentTransactionService->expects($this->never())->method('saveWithTransaction');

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
}
