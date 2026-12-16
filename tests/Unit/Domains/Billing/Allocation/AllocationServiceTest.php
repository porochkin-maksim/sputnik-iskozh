<?php declare(strict_types=1);

namespace Tests\Unit\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Exceptions\ValidationException;
use Tests\TestCase;

class AllocationServiceTest extends TestCase
{
    private AllocationRepositoryInterface $repository;
    private ClaimService                  $claimService;
    private AllocationService             $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository      = $this->createMock(AllocationRepositoryInterface::class);
        $this->claimService    = $this->createMock(ClaimService::class);
        $this->service         = new AllocationService($this->repository, $this->claimService, $this->createMock(\Core\Domains\Billing\Invoice\InvoiceService::class));
    }

    public function test_allocate_throws_when_amount_not_positive(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, -10.0);
    }

    public function test_allocate_throws_when_payment_not_verified(): void
    {
        $payment = $this->makePayment(verified: false, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 100.0);
    }

    public function test_allocate_throws_when_different_accounts(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 2);

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 100.0);
    }

    public function test_allocate_throws_when_insufficient_free_on_payment(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(900.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 200.0);
    }

    public function test_allocate_throws_when_exceeds_claim_remaining(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(400.0);

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 200.0);
    }

    public function test_allocate_saves_entity_with_all_fields(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1, id: 5);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1, id: 10, name: 'Услуга А');

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);

        $saved = (new AllocationEntity())
            ->setId(1)
            ->setPaymentId(5)
            ->setClaimId(10)
            ->setClaimName('Услуга А')
            ->setAccountId(1)
            ->setAmount(200.0)
            ->setServiceId(3)
            ->setCreatedBy(1)
        ;

        $this->repository->method('create')->willReturn($saved);

        $result = $this->service->allocate($payment, $claim, 200.0, 1);

        $this->assertSame(5, $result->getPaymentId());
        $this->assertSame(10, $result->getClaimId());
        $this->assertSame('Услуга А', $result->getClaimName());
        $this->assertSame(1, $result->getAccountId());
        $this->assertSame(200.0, $result->getAmount());
        $this->assertSame(3, $result->getServiceId());
        $this->assertSame(1, $result->getCreatedBy());
    }

    public function test_reverse_marks_allocation_reversed_by_user(): void
    {
        $allocation = (new AllocationEntity())->setId(1)->setClaimId(10)->setAmount(100.0);
        $this->claimService->method('getById')->with(10)->willReturn($this->makeClaim(id: 10));

        $this->repository->expects($this->once())->method('markReversed')
            ->with($this->callback(fn(AllocationEntity $a) => $a->isReversed() && $a->getReversedBy() === 7))
            ->willReturnArgument(0);

        $result = $this->service->reverse($allocation, 7);

        $this->assertTrue($result->isReversed());
        $this->assertSame(7, $result->getReversedBy());
    }

    public function test_reverse_without_user_keeps_reverser_empty(): void
    {
        $allocation = (new AllocationEntity())->setId(1)->setClaimId(10)->setAmount(100.0);
        $this->claimService->method('getById')->with(10)->willReturn($this->makeClaim(id: 10));

        $this->repository->method('markReversed')->willReturnArgument(0);

        $result = $this->service->reverse($allocation);

        $this->assertTrue($result->isReversed());
        $this->assertNull($result->getReversedBy());
    }

    public function test_reverse_rejects_allocation_of_locked_claim(): void
    {
        // период начисления закрыт: блокировка определяется по начислению, у списания своей нет
        $allocation = (new AllocationEntity())->setId(1)->setClaimId(10)->setAmount(100.0);

        $this->claimService->method('getById')->with(10)->willReturn($this->makeClaim(id: 10)->setIsLocked(true));
        $this->repository->expects($this->never())->method('markReversed');

        $this->expectException(ValidationException::class);

        $this->service->reverse($allocation, 7);
    }

    public function test_reverse_allows_allocation_of_open_claim(): void
    {
        $allocation = (new AllocationEntity())->setId(1)->setClaimId(10)->setAmount(100.0);

        $this->claimService->method('getById')->with(10)->willReturn($this->makeClaim(id: 10));
        $this->repository->expects($this->once())->method('markReversed')->willReturnArgument(0);

        $this->assertTrue($this->service->reverse($allocation, 7)->isReversed());
    }

    public function test_allocate_rejects_claim_without_service(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1)->setServiceId(null);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);
        $this->repository->expects($this->never())->method('create');

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 100.0);
    }

    public function test_allocate_stores_service_of_claim(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);
        $this->repository->method('create')->willReturnArgument(0);

        $result = $this->service->allocate($payment, $claim, 100.0);

        $this->assertSame(3, $result->getServiceId());
    }

    public function test_allocate_stores_real_service_of_debt_claim(): void
    {
        // начисление-долг: услуга DEBT (11), настоящая услуга — членские (2)
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1)->setServiceId(11)->setOriginalServiceId(2);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);
        $this->repository->method('create')->willReturnArgument(0);

        $result = $this->service->allocate($payment, $claim, 100.0);

        $this->assertSame(2, $result->getServiceId());
    }

    public function test_allocate_rejects_locked_claim(): void
    {
        $payment = $this->makePayment(verified: true, cost: 1000.0, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1)->setIsLocked(true);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.0);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);
        $this->repository->expects($this->never())->method('create');

        $this->expectException(ValidationException::class);

        $this->service->allocate($payment, $claim, 100.0);
    }

    public function test_allocate_accepts_exact_remainder_in_kopecks(): void
    {
        // 0.3 - 0.1 во float = 0.19999999999999998: остаток 0.20 должен списываться
        $payment = $this->makePayment(verified: true, cost: 0.3, accountId: 1);
        $claim   = $this->makeClaim(cost: 500.0, accountId: 1);

        $this->repository->method('getActiveAllocatedSumByPaymentId')->willReturn(0.1);
        $this->repository->method('getActiveAllocatedSumByClaimId')->willReturn(0.0);
        $this->repository->expects($this->once())->method('create')->willReturnArgument(0);

        $result = $this->service->allocate($payment, $claim, 0.2);

        $this->assertSame(0.2, $result->getAmount());
    }

    private function makePayment(
        bool   $verified = true,
        ?float $cost = null,
        ?int   $accountId = null,
        ?int   $id = null,
    ): PaymentEntity
    {
        $payment = (new PaymentEntity())
            ->setId($id ?? 1)
            ->setVerified($verified)
            ->setCost($cost ?? 1000.0)
            ->setAccountId($accountId ?? 1)
        ;

        return $payment;
    }

    private function makeClaim(
        float  $cost = 500.0,
        ?int   $accountId = null,
        ?int   $id = null,
        ?string $name = null,
    ): ClaimEntity
    {
        $invoice = (new InvoiceEntity())->setAccountId($accountId ?? 1);

        $claim = (new ClaimEntity())
            ->setId($id ?? 1)
            ->setCost($cost)
            ->setInvoice($invoice)
            ->setName($name ?? 'Услуга')
            ->setServiceId(3)
        ;

        return $claim;
    }
}