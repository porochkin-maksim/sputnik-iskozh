<?php declare(strict_types=1);

namespace Tests\Unit\Domains\Billing\Allocation;

use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentService;
use Tests\TestCase;

class BalanceServiceTest extends TestCase
{
    private PaymentService                $paymentService;
    private AllocationRepositoryInterface $repository;
    private BalanceService                $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = $this->createMock(PaymentService::class);
        $this->repository     = $this->createMock(AllocationRepositoryInterface::class);
        $this->service        = new BalanceService($this->paymentService, $this->repository);
    }

    public function test_getBalance_subtracts_active_allocations_from_verified_payments(): void
    {
        $payment = (new PaymentEntity())->setCost(1000.0)->setVerified(true);
        $this->paymentService->method('getVerifiedByAccount')->willReturn(new \Core\Domains\Billing\Payment\PaymentCollection([$payment]));
        $this->repository->method('getActiveAllocatedSumByAccountId')->with(1)->willReturn(300.0);

        $this->assertSame(700.0, $this->service->getBalance(1));
    }

    public function test_getBalance_returns_zero_when_no_verified_payments(): void
    {
        $this->paymentService->method('getVerifiedByAccount')->willReturn(new \Core\Domains\Billing\Payment\PaymentCollection());

        $this->assertSame(0.0, $this->service->getBalance(1));
    }

    public function test_getBalance_excludes_reversed_allocations(): void
    {
        $payment = (new PaymentEntity())->setCost(1000.0)->setVerified(true);
        $this->paymentService->method('getVerifiedByAccount')->willReturn(new \Core\Domains\Billing\Payment\PaymentCollection([$payment]));
        $this->repository->method('getActiveAllocatedSumByAccountId')->with(1)->willReturn(0.0);

        $this->assertSame(1000.0, $this->service->getBalance(1));
    }

    public function test_getFreeAmount_returns_cost_minus_active_allocations(): void
    {
        $payment = (new PaymentEntity())->setId(5)->setCost(1000.0)->setVerified(true);
        $this->paymentService->method('getById')->with(5)->willReturn($payment);
        $this->repository->method('getActiveAllocatedSumByPaymentId')->with(5)->willReturn(400.0);

        $this->assertSame(600.0, $this->service->getFreeAmount(5));
    }

    public function test_getFreeAmount_returns_zero_when_payment_not_found(): void
    {
        $this->paymentService->method('getById')->with(99)->willReturn(null);

        $this->assertSame(0.0, $this->service->getFreeAmount(99));
    }
}