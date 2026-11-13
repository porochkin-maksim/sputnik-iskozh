<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Period;

use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\App\Billing\Period\ClosePeriodCommand;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimFactory;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceCollection;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceFactory;
use Core\Domains\Billing\Invoice\InvoiceSearchResponse;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Period\PeriodCollection;
use Core\Domains\Billing\Period\PeriodEntity;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\Billing\Service\ServiceCatalogService;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Domains\Billing\Transaction\TransactionService;
use Tests\TestCase;

class ClosePeriodCommandTest extends TestCase
{
    private PeriodService           $periodService;
    private InvoiceService          $invoiceService;
    private ClaimService            $claimService;
    private PaymentService          $paymentService;
    private TransactionService      $transactionService;
    private ServiceCatalogService   $serviceService;
    private RecalcClaimsPaidCommand $recalcClaimsPaidCommand;
    private ClosePeriodCommand      $command;

    protected function setUp(): void
    {
        parent::setUp();

        $this->periodService           = $this->createMock(PeriodService::class);
        $this->invoiceService          = $this->createMock(InvoiceService::class);
        $this->claimService            = $this->createMock(ClaimService::class);
        $this->paymentService          = $this->createMock(PaymentService::class);
        $this->transactionService      = $this->createMock(TransactionService::class);
        $this->serviceService          = $this->createMock(ServiceCatalogService::class);
        $this->recalcClaimsPaidCommand = $this->createMock(RecalcClaimsPaidCommand::class);

        $this->command = new ClosePeriodCommand(
            $this->periodService,
            $this->invoiceService,
            $this->claimService,
            $this->paymentService,
            $this->transactionService,
            new ClaimFactory,
            new InvoiceFactory,
            $this->serviceService,
            $this->recalcClaimsPaidCommand,
        );
    }

    public function test_execute_keeps_real_service_for_debt_of_debt(): void
    {
        $closingPeriod = (new PeriodEntity)->setId(2)->setName('2025')->setIsClosed(false);
        $nextPeriod    = (new PeriodEntity)->setId(3)->setName('2026')->setIsClosed(false);

        $closedInvoice = (new InvoiceEntity)->setId(20)->setAccountId(5)->setType(InvoiceTypeEnum::REGULAR);
        $nextInvoice   = (new InvoiceEntity)->setId(30)->setAccountId(5)->setType(InvoiceTypeEnum::REGULAR);

        // неоплаченный долг закрываемого периода: услуга DEBT (7), настоящая услуга — членские (1)
        $debtClaim = (new ClaimEntity)
            ->setId(99)
            ->setServiceId(7)
            ->setOriginalServiceId(1)
            ->setOriginalClaimId(50)
            ->setName('Членский взнос (долг за период 2024)')
            ->setTariff(100.0)
            ->setCost(300.0)
            ->setPaid(0.0)
        ;

        $this->periodService->method('getById')->with(2)->willReturn($closingPeriod);
        $this->periodService->method('getOpenPeriodsAsc')->willReturn(new PeriodCollection([$nextPeriod]));

        $closedResponse = new InvoiceSearchResponse;
        $closedResponse->setItems(new InvoiceCollection([$closedInvoice]));
        $nextResponse = new InvoiceSearchResponse;
        $nextResponse->setItems(new InvoiceCollection([$nextInvoice]));
        $this->invoiceService->method('search')->willReturnOnConsecutiveCalls($closedResponse, $nextResponse);

        $this->claimService->method('getByInvoiceIdSorted')->with(20)->willReturn(new ClaimCollection([$debtClaim]));
        $this->serviceService->method('getByPeriodIdAndType')
            ->with(3, ServiceTypeEnum::DEBT)
            ->willReturn((new ServiceEntity)->setId(11)->setType(ServiceTypeEnum::DEBT))
        ;

        $this->claimService->expects($this->once())
            ->method('save')
            ->with($this->callback(function (ClaimEntity $claim) {
                $this->assertSame(11, $claim->getServiceId());
                $this->assertSame(1, $claim->getOriginalServiceId());
                $this->assertSame(99, $claim->getOriginalClaimId());

                return true;
            }))
            ->willReturnArgument(0)
        ;

        $this->command->execute(2, 1);
    }
}
