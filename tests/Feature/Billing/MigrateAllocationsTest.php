<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Service;
use App\Models\Billing\Transaction;
use Carbon\Carbon;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Feature\FeatureTestCase;

class MigrateAllocationsTest extends FeatureTestCase
{
    use RefreshDatabase;

    private const string COMMAND = 'billing:migrate-allocations';

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\DB::table('billing_state')->update(['activated_at' => null]);
    }

    public function test_activation_migration_transfers_legacy_data_once(): void
    {
        $this->makePaidClaim(500.0);
        $migration = require database_path('migrations/2026_12_19_000003_activate_billing_ledger.php');

        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('billing_allocations', 1);
        $this->assertDatabaseCount('billing_events', 2);
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public function test_activation_migration_rejects_inconsistent_legacy_data(): void
    {
        $this->makePaidClaim(500.0, claimPaid: 400.0);
        $migration = require database_path('migrations/2026_12_19_000003_activate_billing_ledger.php');

        try {
            $migration->up();
            $this->fail('Миграция должна остановиться при расхождении');
        }
        catch (RuntimeException $exception) {
            $this->assertSame('Перенос данных биллинга не завершён', $exception->getMessage());
        }

        $this->assertDatabaseHas('billing_state', ['activated_at' => null]);
        $this->assertDatabaseCount('billing_allocations', 0);
        $this->assertDatabaseCount('billing_events', 0);
    }

    public function test_unknown_date_is_preserved_and_activation_is_atomic(): void
    {
        $this->makePaidClaim(100.0);
        Transaction::query()->update(['created_at' => null]);
        $this->artisan(self::COMMAND, ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseHas('billing_state', ['activated_at' => null]);
        $this->assertDatabaseCount('billing_events', 0);
        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();
        $this->assertDatabaseHas('billing_events', ['kind' => 'opening_allocation', 'accounting_date' => null]);
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public function test_migrates_allocation_transactions_to_billing_allocations(): void
    {
        $invoice = Invoice::factory()->create();
        $payment = $this->makePayment($invoice, 1500.0);
        $claim   = $this->makeClaim($invoice, paid: 500.0);

        $tx = $this->makeTransaction($payment, $claim, 500.0);
        $this->makeTransaction($payment, null, 1000.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(1, Allocation::query()->count());

        $allocation = Allocation::query()->first();
        $this->assertSame($payment->id, $allocation->{Allocation::PAYMENT_ID});
        $this->assertSame($claim->id, $allocation->{Allocation::CLAIM_ID});
        $this->assertSame($claim->name, $allocation->{Allocation::CLAIM_NAME});
        $this->assertSame($invoice->account_id, $allocation->{Allocation::ACCOUNT_ID});
        $this->assertSame(500.0, (float) $allocation->{Allocation::AMOUNT});
        $this->assertSame($claim->service_id, $allocation->{Allocation::SERVICE_ID});
        $this->assertSame($tx->id, $allocation->{Allocation::SOURCE_TRANSACTION_ID});
    }

    public function test_skips_remainder_transactions(): void
    {
        $invoice = Invoice::factory()->create();
        $payment = $this->makePayment($invoice, 1000.0);

        $this->makeTransaction($payment, null, 1000.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(0, Allocation::query()->count());
    }

    public function test_is_idempotent(): void
    {
        $this->makePaidClaim(500.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();
        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(1, Allocation::query()->count());
    }

    public function test_continues_after_partial_transfer(): void
    {
        // первая транзакция уже перенесена прошлым запуском, вторая — нет
        $invoice = Invoice::factory()->create();
        $payment = $this->makePayment($invoice, 500.0);
        $claim1  = $this->makeClaim($invoice, paid: 200.0);
        $claim2  = $this->makeClaim($invoice, paid: 300.0);

        $tx1 = $this->makeTransaction($payment, $claim1, 200.0);
        $this->makeTransaction($payment, $claim2, 300.0);

        Allocation::factory()->create([
            Allocation::PAYMENT_ID            => $payment->id,
            Allocation::CLAIM_ID              => $claim1->id,
            Allocation::ACCOUNT_ID            => $invoice->account_id,
            Allocation::SERVICE_ID            => $claim1->service_id,
            Allocation::AMOUNT                => 200.0,
            Allocation::SOURCE_TRANSACTION_ID => $tx1->id,
        ]);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(2, Allocation::query()->count());
        $this->assertEqualsWithDelta(500.0, (float) Allocation::query()->sum(Allocation::AMOUNT), 0.001);
    }

    public function test_dry_run_does_not_create_allocations(): void
    {
        $this->makePaidClaim(500.0);

        $this->artisan(self::COMMAND, ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Allocation::query()->count());
    }

    public function test_dry_run_reports_failed_reconciliation(): void
    {
        $this->makePaidClaim(500.0, claimPaid: 400.0);

        $this->artisan(self::COMMAND, ['--dry-run' => true])->assertFailed();
    }

    public function test_resolves_real_service_of_debt_claim(): void
    {
        $invoice         = Invoice::factory()->create();
        $payment         = $this->makePayment($invoice, 300.0);
        $originalService = Service::factory()->create();
        $claim           = $this->makeClaim($invoice, paid: 300.0, attributes: [
            Claim::ORIGINAL_SERVICE_ID => $originalService->id,
        ]);

        $this->makeTransaction($payment, $claim, 300.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame($originalService->id, Allocation::query()->first()->{Allocation::SERVICE_ID});
    }

    public function test_sets_created_at_from_original_transaction(): void
    {
        $createdAt = Carbon::parse('2025-06-15 10:30:00');

        $this->makePaidClaim(500.0, transactionAttributes: [Transaction::CREATED_AT => $createdAt]);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(
            $createdAt->format('Y-m-d H:i:s'),
            Allocation::query()->first()->{Allocation::CREATED_AT}->format('Y-m-d H:i:s'),
        );
    }

    public function test_skips_zero_cost_transactions(): void
    {
        $invoice = Invoice::factory()->create();
        $payment = $this->makePayment($invoice, 500.0);
        $claim   = $this->makeClaim($invoice, paid: 500.0);

        $this->makeTransaction($payment, $claim, 500.0);
        $this->makeTransaction($payment, $claim, 0.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $this->assertSame(1, Allocation::query()->count());
    }

    public function test_ignores_paid_of_outcome_invoices(): void
    {
        // расходный счёт: paid = cost без списаний — это не расхождение
        $invoice = Invoice::factory()->create([Invoice::TYPE => InvoiceTypeEnum::OUTCOME->value]);
        $this->makeClaim($invoice, paid: 700.0);

        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();
    }

    public function test_fails_on_negative_cost(): void
    {
        $this->makePaidClaim(-500.0);

        $this->assertNothingTransferred();
    }

    public function test_fails_on_payment_without_account(): void
    {
        $this->makePaidClaim(500.0, paymentAttributes: [Payment::ACCOUNT_ID => null]);

        $this->assertNothingTransferred();
    }

    public function test_fails_on_unverified_payment(): void
    {
        $this->makePaidClaim(500.0, paymentAttributes: [Payment::VERIFIED => false]);

        $this->assertNothingTransferred();
    }

    public function test_fails_on_payment_and_claim_of_different_accounts(): void
    {
        $payment = $this->makePayment(Invoice::factory()->create(), 500.0);
        $claim   = $this->makeClaim(Invoice::factory()->create(), paid: 500.0);

        $this->makeTransaction($payment, $claim, 500.0);

        $this->assertNothingTransferred();
    }

    public function test_fails_when_claim_paid_differs_from_allocations(): void
    {
        $this->makePaidClaim(500.0, claimPaid: 400.0);

        $this->assertNothingTransferred();
    }

    public function test_fails_when_account_balance_differs(): void
    {
        // поступление 1500, а транзакций по нему только на 500: старый остаток 0, новый — 1000
        $this->makePaidClaim(500.0, paymentAttributes: [Payment::COST => 1500.0]);

        $this->assertNothingTransferred();
    }

    public function test_fails_when_old_write_path_changed_transferred_transaction(): void
    {
        // после переноса старая запись пересоздала транзакцию под новым id
        $this->makePaidClaim(500.0);
        $this->artisan(self::COMMAND, ['--force' => true])->assertSuccessful();

        $old = Transaction::query()->firstOrFail();
        $this->makeTransaction($old->payment, $old->claim, 500.0);
        $old->delete();

        $this->artisan(self::COMMAND, ['--force' => true])->assertFailed();

        $this->assertSame(1, Allocation::query()->count());
    }

    private function assertNothingTransferred(): void
    {
        $this->artisan(self::COMMAND, ['--force' => true])->assertFailed();

        $this->assertSame(0, Allocation::query()->count());
    }

    /** Поступление, полностью списанное одной транзакцией на одно начисление. */
    private function makePaidClaim(
        float  $cost,
        ?float $claimPaid = null,
        array  $paymentAttributes = [],
        array  $transactionAttributes = [],
    ): void
    {
        $invoice = Invoice::factory()->create();
        $payment = $this->makePayment($invoice, $cost, $paymentAttributes);
        $claim   = $this->makeClaim($invoice, paid: $claimPaid ?? $cost);

        $this->makeTransaction($payment, $claim, $cost, $transactionAttributes);
    }

    private function makePayment(Invoice $invoice, float $cost, array $attributes = []): Payment
    {
        return Payment::factory()->create([
            Payment::INVOICE_ID => $invoice->id,
            Payment::ACCOUNT_ID => $invoice->account_id,
            Payment::COST       => $cost,
            Payment::VERIFIED   => true,
            ...$attributes,
        ]);
    }

    private function makeClaim(Invoice $invoice, float $paid, array $attributes = []): Claim
    {
        $invoice->increment('paid', $paid);
        if ($invoice->type === InvoiceTypeEnum::OUTCOME->value) {
            $invoice->update(['cost' => $paid]);
        }

        return Claim::factory()->create([
            Claim::COST => $paid,
            Claim::INVOICE_ID => $invoice->id,
            Claim::PAID       => $paid,
            ...$attributes,
        ]);
    }

    private function makeTransaction(Payment $payment, ?Claim $claim, float $cost, array $attributes = []): Transaction
    {
        return Transaction::query()->forceCreate([
            Transaction::PAYMENT_ID => $payment->id,
            Transaction::CLAIM_ID   => $claim?->id,
            Transaction::COST       => $cost,
            ...$attributes,
        ]);
    }
}
