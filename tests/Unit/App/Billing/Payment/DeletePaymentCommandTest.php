<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use App\Services\OData\ODataConfigService;
use Core\App\Billing\Payment\DeletePaymentCommand;
use Core\App\Billing\Payment\ExportPaymentToODataCommand;
use Core\Contracts\ODataGatewayInterface;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Exceptions\ValidationException;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

class DeletePaymentCommandTest extends TestCase
{
    private const int PAYMENT_ID = 5;

    private ODataGatewayInterface&MockObject       $api;
    private PaymentService&MockObject              $paymentService;
    private AllocationRepositoryInterface&MockObject $allocationRepository;
    private InvoiceService&MockObject               $invoiceService;
    private InMemoryPaymentOdataDocumentRepository $repository;
    private DeletePaymentCommand                   $command;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api                = $this->createMock(ODataGatewayInterface::class);
        $this->paymentService     = $this->createMock(PaymentService::class);
        $this->allocationRepository = $this->createMock(AllocationRepositoryInterface::class);
        $this->invoiceService     = $this->createMock(InvoiceService::class);
        $this->repository         = new InMemoryPaymentOdataDocumentRepository();

        $this->paymentService->method('getById')->willReturn(new PaymentEntity()->setId(self::PAYMENT_ID));

        $this->repository->add(new PaymentOdataDocumentEntity()
            ->setPaymentId(self::PAYMENT_ID)
            ->setBasis(PaymentOdataDocumentEntity::BASIS_PROCEEDS)
            ->setCost(1000.0)
            ->setOdataRefKey('ref-1')
            ->setOdataStatus(PaymentExportStatusEnum::EXPORTED));

        $this->command = new DeletePaymentCommand(
            $this->allocationRepository,
            $this->paymentService,
            $this->invoiceService,
            new ExportPaymentToODataCommand(
                $this->api,
                $this->repository,
                $this->paymentService,
                $this->createMock(\Core\Domains\Billing\Transaction\TransactionService::class),
                $this->createMock(\Core\Domains\Option\OptionService::class),
                new ODataConfigService(),
            ),
        );
    }

    public function test_exported_payment_is_deleted_from_1c_and_database(): void
    {
        $this->allocationRepository->method('hasActiveByPaymentId')->willReturn(false);

        $this->api->expects($this->once())->method('deleteDocument')->with($this->anything(), 'ref-1');
        $this->paymentService->expects($this->once())->method('deleteById')->with(self::PAYMENT_ID)->willReturn(true);

        $this->assertTrue($this->command->execute(self::PAYMENT_ID));
    }

    public function test_allocated_payment_is_rejected_before_touching_1c(): void
    {
        $this->allocationRepository->method('hasActiveByPaymentId')->willReturn(true);

        $this->api->expects($this->never())->method('deleteDocument');
        $this->paymentService->expects($this->never())->method('deleteById');

        $this->expectException(ValidationException::class);

        $this->command->execute(self::PAYMENT_ID);
    }

    public function test_payment_is_kept_when_1c_delete_fails(): void
    {
        $this->allocationRepository->method('hasActiveByPaymentId')->willReturn(false);

        $this->api->method('deleteDocument')->willThrowException(new \RuntimeException('1С недоступна'));
        $this->paymentService->expects($this->never())->method('deleteById');

        try {
            $this->command->execute(self::PAYMENT_ID);
            $this->fail('Ожидалось ValidationException');
        } catch (ValidationException) {
        }

        $this->assertCount(1, $this->repository->getByPaymentId(self::PAYMENT_ID));
    }
}
