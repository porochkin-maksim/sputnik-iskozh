<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Invoice;

use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationSearchResponse;
use Core\Domains\Billing\Allocation\AllocationSearcher;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceCollection;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceSearchResponse;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentCollection;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Period\PeriodCollection;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Exceptions\ValidationException;
use Tests\TestCase;

class RecalcClaimsPaidCommandTest extends TestCase
{
    private InvoiceService          $invoiceService;
    private ClaimService            $claimService;
    private AllocationService       $allocationService;
    private AllocationRepositoryInterface $allocationRepository;
    private PaymentService          $paymentService;
    private PeriodService           $periodService;
    private RecalcClaimsPaidCommand $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->invoiceService     = $this->createMock(InvoiceService::class);
        $this->claimService       = $this->createMock(ClaimService::class);
        $this->allocationService  = $this->createMock(AllocationService::class);
        $this->allocationRepository = $this->createMock(AllocationRepositoryInterface::class);
        $this->paymentService     = $this->createMock(PaymentService::class);
        $this->periodService      = $this->createMock(PeriodService::class);

        $this->command = new RecalcClaimsPaidCommand(
            $this->invoiceService,
            $this->claimService,
            $this->allocationService,
            $this->allocationRepository,
            $this->paymentService,
            $this->periodService,
        );
    }

    public function test_execute_returns_early_when_invoice_not_found(): void
    {
        $response = new InvoiceSearchResponse;
        $response->setItems(new InvoiceCollection);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->with($this->isInstanceOf(InvoiceSearcher::class))
            ->willReturn($response)
        ;

        $this->claimService->expects($this->never())->method('getByInvoiceIdSorted');
        $this->invoiceService->expects($this->never())->method('save');

        $this->command->execute(999);
    }

    public function test_execute_saves_invoice_when_no_claims(): void
    {
        $invoice = new InvoiceEntity;
        $invoice->setId(1);

        $invoiceResponse = new InvoiceSearchResponse;
        $invoiceResponse->setItems(new InvoiceCollection([$invoice]));

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->with($this->isInstanceOf(InvoiceSearcher::class))
            ->willReturn($invoiceResponse)
        ;

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection)
        ;

        $this->invoiceService->expects($this->once())
            ->method('save')
            ->with($this->callback(fn(InvoiceEntity $i) => $i->getCost() === 0.0))
        ;

        $this->command->execute(1);
    }

    public function test_execute_recalculates_cost_from_tariff_times_quantity(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $service = (new ServiceEntity)->setType(ServiceTypeEnum::MEMBERSHIP_FEE);
        $claim   = (new ClaimEntity)
            ->setId(100)->setServiceId(1)->setService($service)
            ->setTariff(1234.56)->setQuantity(1);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $savedClaims = null;
        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnCallback(function (ClaimCollection $c) use (&$savedClaims) {
                $savedClaims = $c;
                return $c;
            });

        $savedInvoice = null;
        $this->invoiceService->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (InvoiceEntity $i) use (&$savedInvoice) {
                $savedInvoice = $i;
                return $i;
            });

        $this->command->execute(1);

        $this->assertNotNull($savedClaims);
        $this->assertSame(1234.56, $savedClaims->first()->getCost());
        $this->assertNotNull($savedInvoice);
        $this->assertSame(1235.0, $savedInvoice->getCost());
        $this->assertEqualsWithDelta(0.44, $savedInvoice->getRounding(), 0.0001);
    }

    public function test_execute_releases_excess_when_tariff_decreases(): void
    {
        $invoice   = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $service   = (new ServiceEntity)->setType(ServiceTypeEnum::MEMBERSHIP_FEE);
        $claim     = (new ClaimEntity)->setId(100)->setServiceId(1)->setService($service)->setTariff(500.0)->setQuantity(1)->setPaid(800.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('search')
            ->willReturn((new AllocationSearchResponse)->setItems(new AllocationCollection([
                (new AllocationEntity())->setId(1)->setPaymentId(50)->setClaimId(100)->setAmount(800.0),
            ])));

        $this->allocationService->expects($this->once())
            ->method('reverse');

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $this->allocationRepository->method('getActiveAllocatedSumByPaymentId')
            ->willReturn(0.0);

        $savedClaims = null;
        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnCallback(function (ClaimCollection $c) use (&$savedClaims) {
                $savedClaims = $c;
                return $c;
            });

        $this->invoiceService->expects($this->once())
            ->method('save');

        $this->command->execute(1);

        $this->assertNotNull($savedClaims);
        $this->assertSame(500.0, $savedClaims->first()->getPaid());
    }

    public function test_execute_distributes_unallocated_transactions(): void
    {
        $accountId = 10;
        $invoice   = (new InvoiceEntity)->setId(1)->setAccountId($accountId);
        $service   = (new ServiceEntity)->setType(ServiceTypeEnum::MEMBERSHIP_FEE);
        $claim     = (new ClaimEntity)->setId(100)->setServiceId(1)->setService($service)->setTariff(1000.0)->setQuantity(1)->setPaid(0.0);
        $payment   = (new PaymentEntity)->setId(50)->setCost(1000.0)->setPaidAt(\Carbon\Carbon::now());

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->with($accountId)
            ->willReturn(new PaymentCollection([$payment]));

        $this->allocationRepository->method('getActiveAllocatedSumByPaymentId')
            ->willReturn(0.0);

        $this->allocationService->expects($this->exactly(1))
            ->method('allocate');

        $savedClaims = null;
        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnCallback(function (ClaimCollection $c) use (&$savedClaims) {
                $savedClaims = $c;
                return $c;
            });

        $this->invoiceService->expects($this->once())
            ->method('save');

        $this->command->execute(1);

        $this->assertNotNull($savedClaims);
        $this->assertSame(1000.0, $savedClaims->first()->getPaid());
    }

    public function test_execute_calculates_debt_proportional_to_rounded_cost(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $debtSvc = (new ServiceEntity)->setType(ServiceTypeEnum::DEBT);
        $otherSvc = (new ServiceEntity)->setType(ServiceTypeEnum::OTHER);

        $debtClaim  = (new ClaimEntity)->setId(100)->setServiceId(1)->setService($debtSvc)->setTariff(100.50)->setQuantity(1)->setPaid(0.0);
        $otherClaim = (new ClaimEntity)->setId(101)->setServiceId(2)->setService($otherSvc)->setTariff(200.25)->setQuantity(1)->setPaid(0.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$debtClaim, $otherClaim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnArgument(0);

        $this->invoiceService->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (InvoiceEntity $i) {
                $this->assertSame(301.0, $i->getCost());
                $this->assertEqualsWithDelta(0.25, $i->getRounding(), 0.0001);
                $this->assertEqualsWithDelta(100.58, $i->getDebt(), 0.01);
                return $i;
            });

        $this->command->execute(1);
    }

    public function test_execute_rounds_down_when_cents_below_50(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $service = (new ServiceEntity)->setType(ServiceTypeEnum::OTHER);
        $claim   = (new ClaimEntity)->setId(100)->setServiceId(1)->setService($service)->setTariff(100.20)->setQuantity(1)->setPaid(0.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnArgument(0);

        $this->invoiceService->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (InvoiceEntity $i) {
                $this->assertSame(100.0, $i->getCost());
                $this->assertEqualsWithDelta(-0.20, $i->getRounding(), 0.0001);
                return $i;
            });

        $this->command->execute(1);
    }

    public function test_execute_rounds_up_when_cents_at_50(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $service = (new ServiceEntity)->setType(ServiceTypeEnum::OTHER);
        $claim   = (new ClaimEntity)->setId(100)->setServiceId(1)->setService($service)->setTariff(100.50)->setQuantity(1)->setPaid(0.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnArgument(0);

        $this->invoiceService->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (InvoiceEntity $i) {
                $this->assertSame(101.0, $i->getCost());
                $this->assertSame(0.50, $i->getRounding());
                return $i;
            });

        $this->command->execute(1);
    }

    public function test_execute_defaults_quantity_to_one(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(10);
        $service = (new ServiceEntity)->setType(ServiceTypeEnum::MEMBERSHIP_FEE);
        $claim   = (new ClaimEntity)
            ->setId(100)->setServiceId(1)->setService($service)
            ->setTariff(2500.0)->setQuantity(0)->setPaid(0.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $savedClaims = null;
        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnCallback(function (ClaimCollection $c) use (&$savedClaims) {
                $savedClaims = $c;
                return $c;
            });

        $this->invoiceService->expects($this->once())
            ->method('save');

        $this->command->execute(1);

        $this->assertNotNull($savedClaims);
        $this->assertSame(1.0, $savedClaims->first()->getQuantity());
        $this->assertSame(2500.0, $savedClaims->first()->getCost());
    }

    public function test_execute_skips_rounding_for_account_id_1(): void
    {
        $invoice = (new InvoiceEntity)->setId(1)->setAccountId(1);
        $service = (new ServiceEntity)->setType(ServiceTypeEnum::MEMBERSHIP_FEE);
        $claim   = (new ClaimEntity)
            ->setId(100)->setServiceId(1)->setService($service)
            ->setTariff(1234.56)->setQuantity(1)->setPaid(0.0);

        $this->invoiceService->expects($this->once())
            ->method('search')
            ->willReturn((new InvoiceSearchResponse)->setItems(new InvoiceCollection([$invoice])));

        $this->claimService->expects($this->once())
            ->method('getByInvoiceIdSorted')
            ->with(1)
            ->willReturn(new ClaimCollection([$claim]));

        $this->allocationRepository->method('getActiveAllocatedSumByClaimId')
            ->willReturn(0.0);

        $this->paymentService->expects($this->any())
            ->method('getVerifiedByAccount')
            ->willReturn(new PaymentCollection);

        $this->claimService->expects($this->once())
            ->method('saveCollection')
            ->willReturnArgument(0);

        $this->invoiceService->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (InvoiceEntity $i) {
                $this->assertSame(1234.56, $i->getCost());
                $this->assertSame(0.0, $i->getRounding());
                return $i;
            });

        $this->command->execute(1);
    }
}
