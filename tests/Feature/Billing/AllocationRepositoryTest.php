<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Payment;
use App\Models\Billing\Invoice;
use App\Models\Account\Account;
use App\Models\User;
use Carbon\Carbon;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationSearcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\FeatureTestCase;

class AllocationRepositoryTest extends FeatureTestCase
{
    use RefreshDatabase;

    private AllocationRepositoryInterface $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(AllocationRepositoryInterface::class);
    }

    public function test_create_and_get_by_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        $entity = (new AllocationEntity())
            ->setPaymentId($payment->id)
            ->setClaimId($claim->id)
            ->setClaimName($claim->name)
            ->setAccountId($invoice->account_id)
            ->setAmount(500.0)
            ->setServiceId($claim->service_id)
        ;

        $saved = $this->repository->create($entity);

        $this->assertNotNull($saved->getId());
        $this->assertSame(500.0, $saved->getAmount());
        $this->assertSame($claim->service_id, $saved->getServiceId());
        $this->assertSame($payment->id, $saved->getPaymentId());
        $this->assertSame($claim->id, $saved->getClaimId());
        $this->assertSame($claim->name, $saved->getClaimName());
        $this->assertSame($invoice->account_id, $saved->getAccountId());
    }

    public function test_get_active_allocated_sum_by_payment_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 300.0,
            'service_id' => $claim->service_id,
        ]);
        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 200.0,
            'service_id' => $claim->service_id,
            'reversed_at' => now(),
        ]);

        $this->assertSame(300.0, $this->repository->getActiveAllocatedSumByPaymentId($payment->id));
    }

    public function test_get_active_allocated_sum_by_claim_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 400.0,
            'service_id' => $claim->service_id,
        ]);

        $this->assertSame(400.0, $this->repository->getActiveAllocatedSumByClaimId($claim->id));
    }

    public function test_get_active_allocated_sum_by_account_id(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->create(['account_id' => $account->id]);
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $account->id,
            'amount' => 250.0,
            'service_id' => $claim->service_id,
        ]);

        $this->assertSame(250.0, $this->repository->getActiveAllocatedSumByAccountId($account->id));
    }

    public function test_has_active_by_payment_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 100.0,
            'service_id' => $claim->service_id,
        ]);

        $this->assertTrue($this->repository->hasActiveByPaymentId($payment->id));
        $this->assertFalse($this->repository->hasActiveByPaymentId(999));
    }

    public function test_has_active_by_claim_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 100.0,
            'service_id' => $claim->service_id,
        ]);

        $this->assertTrue($this->repository->hasActiveByClaimId($claim->id));
        $this->assertFalse($this->repository->hasActiveByClaimId(999));
    }

    public function test_source_transaction_id_is_unique(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 100.0,
            'service_id' => $claim->service_id,
            'source_transaction_id' => 12345,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'amount' => 50.0,
            'service_id' => $claim->service_id,
            'source_transaction_id' => 12345,
        ]);
    }

    public function test_after_claim_deletion_allocation_kept_with_null_claim_id(): void
    {
        $payment = Payment::factory()->create();
        $claim = Claim::factory()->create();
        $invoice = $claim->invoice;

        Allocation::factory()->create([
            'payment_id' => $payment->id,
            'claim_id' => $claim->id,
            'account_id' => $invoice->account_id,
            'claim_name' => 'Услуга А',
            'amount' => 300.0,
            'service_id' => $claim->service_id,
        ]);

        $claim->delete();

        $allocation = Allocation::query()->first();

        $this->assertNull($allocation->claim_id);
        $this->assertSame('Услуга А', $allocation->claim_name);
        $this->assertSame($invoice->account_id, $allocation->account_id);
    }

    public function test_create_rejects_already_saved_allocation(): void
    {
        $saved = $this->repository->create($this->newEntity());

        $this->expectException(\LogicException::class);

        $this->repository->create($saved);
    }

    public function test_reverse_without_user_is_persisted(): void
    {
        $saved = $this->repository->create($this->newEntity());

        $this->repository->markReversed($saved->reverse(null, Carbon::now()));

        $reloaded = $this->repository->getById($saved->getId());
        $this->assertTrue($reloaded->isReversed());
        $this->assertNull($reloaded->getReversedBy());
    }

    public function test_mark_reversed_does_not_change_amount(): void
    {
        $saved = $this->repository->create($this->newEntity());

        $saved->setAmount(999.0);
        $this->repository->markReversed($saved->reverse(null, Carbon::now()));

        $this->assertSame(500.0, $this->repository->getById($saved->getId())->getAmount());
    }

    public function test_second_reversal_does_not_overwrite_first(): void
    {
        $first  = User::factory()->create();
        $second = User::factory()->create();
        $saved  = $this->repository->create($this->newEntity());
        $stale  = $this->repository->getById($saved->getId());

        $this->repository->markReversed($saved->reverse($first->id, Carbon::now()));

        try {
            $this->repository->markReversed($stale->reverse($second->id, Carbon::now()));
            $this->fail('Ожидалось исключение повторного сторно');
        }
        catch (\LogicException) {
        }

        $this->assertSame($first->id, $this->repository->getById($saved->getId())->getReversedBy());
    }

    private function newEntity(): AllocationEntity
    {
        $payment = Payment::factory()->create();
        $claim   = Claim::factory()->create();

        return (new AllocationEntity())
            ->setPaymentId($payment->id)
            ->setClaimId($claim->id)
            ->setClaimName($claim->name)
            ->setAccountId($claim->invoice->account_id)
            ->setAmount(500.0)
            ->setServiceId($claim->service_id);
    }
}
