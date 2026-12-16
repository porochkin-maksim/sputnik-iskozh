<?php declare(strict_types=1);

namespace Tests\Unit\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationService;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Payment\PaymentCollection;
use Core\Domains\Billing\Payment\PaymentEntity;
use Tests\TestCase;

class AllocationServiceFifoTest extends TestCase
{
    private AllocationRepositoryInterface $repository;
    private AllocationService             $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository     = $this->createMock(AllocationRepositoryInterface::class);
        $this->service        = new AllocationService($this->repository, $this->createMock(ClaimService::class), $this->createMock(\Core\Domains\Billing\Invoice\InvoiceService::class));
    }

    public function test_planFifo_allocates_across_multiple_payments_in_paid_at_order(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0),
            $this->makePayment(id: 2, paidAt: '2026-01-02', cost: 2000.0),
        ]);

        $claim = $this->makeClaim(cost: 1500.0, accountId: 1);

        $freeAmounts = [1 => 800.0, 2 => 2000.0];

        $result = $this->service->planFifo($claim, 1500.0, $payments, $freeAmounts);

        $items = $result;
        $this->assertCount(2, $items);
        $this->assertSame(1, $items->first()->getPaymentId());
        $this->assertSame(800.0, $items->first()->getAmount());
        $this->assertSame(2, $items->last()->getPaymentId());
        $this->assertSame(700.0, $items->last()->getAmount());
    }

    public function test_planFifo_has_no_float_tail(): void
    {
        // 1.0 - 0.7 - 0.2 во float = 0.10000000000000003: не должно быть «хвоста» с четвёртого поступления
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 0.7),
            $this->makePayment(id: 2, paidAt: '2026-01-02', cost: 0.2),
            $this->makePayment(id: 3, paidAt: '2026-01-03', cost: 0.1),
            $this->makePayment(id: 4, paidAt: '2026-01-04', cost: 5.0),
        ]);

        $claim = $this->makeClaim(cost: 1.0, accountId: 1);

        $result = $this->service->planFifo($claim, 1.0, $payments, [1 => 0.7, 2 => 0.2, 3 => 0.1, 4 => 5.0]);

        $amounts = array_map(static fn($a) => $a->getAmount(), iterator_to_array($result, false));
        $this->assertSame([0.7, 0.2, 0.1], $amounts);
    }

    public function test_planFifo_sets_real_service_of_debt_claim(): void
    {
        $payments = new PaymentCollection([$this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0)]);
        $claim    = $this->makeClaim(cost: 100.0, accountId: 1)->setServiceId(11)->setOriginalServiceId(2);

        $result = $this->service->planFifo($claim, 100.0, $payments, [1 => 1000.0]);

        $this->assertSame(2, $result->first()->getServiceId());
    }

    public function test_planFifo_skips_payment_with_zero_free_amount(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0),
            $this->makePayment(id: 2, paidAt: '2026-01-02', cost: 2000.0),
        ]);

        $claim = $this->makeClaim(cost: 1500.0, accountId: 1);

        $freeAmounts = [1 => 0.0, 2 => 2000.0];

        $result = $this->service->planFifo($claim, 1500.0, $payments, $freeAmounts);

        $items = $result;
        $this->assertCount(1, $items);
        $this->assertSame(2, $items->first()->getPaymentId());
        $this->assertSame(1500.0, $items->first()->getAmount());
    }

    public function test_planFifo_partial_allocation_from_one_payment(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0),
        ]);

        $claim = $this->makeClaim(cost: 300.0, accountId: 1);

        $freeAmounts = [1 => 1000.0];

        $result = $this->service->planFifo($claim, 300.0, $payments, $freeAmounts);

        $items = $result;
        $this->assertCount(1, $items);
        $this->assertSame(300.0, $items->first()->getAmount());
    }

    public function test_planFifo_puts_null_paid_at_last(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: null, cost: 1000.0),
            $this->makePayment(id: 2, paidAt: '2026-01-01', cost: 2000.0),
        ]);

        $claim = $this->makeClaim(cost: 2500.0, accountId: 1);

        $freeAmounts = [1 => 1000.0, 2 => 2000.0];

        $result = $this->service->planFifo($claim, 2500.0, $payments, $freeAmounts);

        $items = $result;
        $this->assertSame(2, $items->first()->getPaymentId());
        $this->assertSame(1, $items->last()->getPaymentId());
    }

    public function test_planFifo_stops_when_claim_fully_covered(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0),
            $this->makePayment(id: 2, paidAt: '2026-01-02', cost: 2000.0),
        ]);

        $claim = $this->makeClaim(cost: 800.0, accountId: 1);

        $freeAmounts = [1 => 1000.0, 2 => 2000.0];

        $result = $this->service->planFifo($claim, 800.0, $payments, $freeAmounts);

        $items = $result;
        $this->assertCount(1, $items);
        $this->assertSame(1, $items->first()->getPaymentId());
        $this->assertSame(800.0, $items->first()->getAmount());
    }

    public function test_planFifo_returns_empty_when_claim_has_no_remaining(): void
    {
        $payments = new PaymentCollection([
            $this->makePayment(id: 1, paidAt: '2026-01-01', cost: 1000.0),
        ]);

        $claim = $this->makeClaim(cost: 500.0, accountId: 1);

        $freeAmounts = [1 => 1000.0];

        $result = $this->service->planFifo($claim, 0.0, $payments, $freeAmounts);

        $this->assertCount(0, $result);
    }

    private function makePayment(int $id, ?string $paidAt, float $cost): PaymentEntity
    {
        $payment = (new PaymentEntity())->setId($id)->setCost($cost);

        if ($paidAt !== null) {
            $payment->setPaidAt(Carbon::parse($paidAt));
        }

        return $payment;
    }

    private function makeClaim(float $cost, int $accountId): ClaimEntity
    {
        $invoice = (new InvoiceEntity())->setAccountId($accountId);

        return (new ClaimEntity())
            ->setCost($cost)
            ->setServiceId(3)
            ->setInvoice($invoice);
    }
}