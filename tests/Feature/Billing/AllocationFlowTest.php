<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Account\Account;
use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Period;
use App\Models\Billing\Service;
use App\Models\Billing\Transaction;
use Carbon\Carbon;
use Core\App\Billing\Allocation\AllocateAllCommand;
use Core\App\Billing\Allocation\AllocateCommand;
use Core\App\Billing\Allocation\ReverseAllocationCommand;
use Core\App\Billing\Claim\DeleteClaimCommand;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\App\Billing\Payment\ResetPeriodPaymentsCommand;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Exceptions\ValidationException;
use Tests\Feature\FeatureTestCase;

/**
 * Сценарии этапа 3 на настоящей базе: деньги лежат на балансе лицевого счёта,
 * списания — неизменяемые записи, `paid` — сумма действующих списаний.
 */
class AllocationFlowTest extends FeatureTestCase
{
    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = Account::factory()->create();
    }

    public function test_allocate_writes_allocation_and_paid_from_balance(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $payment = $this->makePayment(1500.0);

        app(AllocateCommand::class)->execute($claim->id, 400.0);

        $allocation = Allocation::query()->sole();
        $this->assertSame($payment->id, $allocation->{Allocation::PAYMENT_ID});
        $this->assertSame($claim->id, $allocation->{Allocation::CLAIM_ID});
        $this->assertSame($this->account->id, $allocation->{Allocation::ACCOUNT_ID});
        $this->assertSame(400.0, (float) $allocation->{Allocation::AMOUNT});

        $this->assertSame(400.0, $this->paidOf($claim));
        $this->assertSame(400.0, (float) $invoice->refresh()->{Invoice::PAID});
        $this->assertSame(1100.0, $this->balance());
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_allocate_takes_payments_in_fifo_order(): void
    {
        $claim = $this->makeClaim($this->makeInvoice(), 1000.0);
        $late  = $this->makePayment(700.0, Carbon::parse('2026-03-01'));
        $early = $this->makePayment(600.0, Carbon::parse('2026-01-01'));

        app(AllocateCommand::class)->execute($claim->id, 1000.0);

        $this->assertSame(600.0, $this->allocatedFrom($early));
        $this->assertSame(400.0, $this->allocatedFrom($late));
    }

    public function test_allocate_without_enough_money_changes_nothing(): void
    {
        $claim = $this->makeClaim($this->makeInvoice(), 1000.0);
        $this->makePayment(300.0);

        try {
            app(AllocateCommand::class)->execute($claim->id, 500.0);
            $this->fail('Ожидался отказ: на балансе меньше, чем списывается');
        }
        catch (ValidationException) {
        }

        $this->assertSame(0, Allocation::query()->count());
        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(300.0, $this->balance());
    }

    public function test_allocate_ignores_unverified_payment(): void
    {
        $claim = $this->makeClaim($this->makeInvoice(), 1000.0);
        $this->makePayment(1000.0, verified: false);

        $this->expectException(ValidationException::class);

        app(AllocateCommand::class)->execute($claim->id, 500.0);
    }

    public function test_allocate_all_pays_what_balance_covers_and_is_idempotent(): void
    {
        $invoice = $this->makeInvoice();
        $first   = $this->makeClaim($invoice, 1000.0);
        $second  = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1300.0);

        app(AllocateAllCommand::class)->execute($this->account->id);
        app(AllocateAllCommand::class)->execute($this->account->id);

        $this->assertSame(1300.0, $this->paidOf($first) + $this->paidOf($second));
        $this->assertSame(1300.0, (float) Allocation::query()->sum(Allocation::AMOUNT));
        $this->assertSame(1300.0, (float) $invoice->refresh()->{Invoice::PAID});
        $this->assertSame(0.0, $this->balance());
    }

    public function test_allocate_all_pays_older_period_first_and_debt_before_fee(): void
    {
        $newInvoice = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $newClaim   = $this->makeClaim($newInvoice, 500.0);
        $oldInvoice = $this->makeInvoice(Carbon::parse('2026-01-01'));
        $oldFee     = $this->makeClaim($oldInvoice, 500.0, ServiceTypeEnum::MEMBERSHIP_FEE);
        $oldDebt    = $this->makeClaim($oldInvoice, 500.0, ServiceTypeEnum::DEBT);
        $this->makePayment(700.0);

        app(AllocateAllCommand::class)->execute($this->account->id);

        $this->assertSame(500.0, $this->paidOf($oldDebt));
        $this->assertSame(200.0, $this->paidOf($oldFee));
        $this->assertSame(0.0, $this->paidOf($newClaim));
    }

    public function test_money_left_on_balance_pays_claim_of_next_period(): void
    {
        $oldInvoice = $this->makeInvoice(Carbon::parse('2026-01-01'));
        $oldClaim   = $this->makeClaim($oldInvoice, 1000.0);
        $this->makePayment(1600.0);

        app(AllocateAllCommand::class)->execute($this->account->id);
        $this->assertSame(600.0, $this->balance());

        // период закрыт: начисление заморожено, деньги на балансе — нет
        $oldClaim->forceFill([Claim::IS_LOCKED => true])->save();
        $oldInvoice->forceFill([Invoice::IS_LOCKED => true])->save();

        $nextInvoice = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $nextClaim   = $this->makeClaim($nextInvoice, 900.0);

        app(AllocateAllCommand::class)->execute($this->account->id);

        $this->assertSame(1000.0, $this->paidOf($oldClaim));
        $this->assertSame(600.0, $this->paidOf($nextClaim));
        $this->assertSame(0.0, $this->balance());
    }

    public function test_allocate_all_skips_outcome_invoice(): void
    {
        $invoice = $this->makeInvoice(type: InvoiceTypeEnum::OUTCOME);
        $claim   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1000.0);

        app(AllocateAllCommand::class)->execute($this->account->id);

        $this->assertSame(0, Allocation::query()->count());
        $this->assertSame(0.0, $this->paidOf($claim));
    }

    public function test_allocate_all_can_be_limited_to_one_invoice(): void
    {
        $oldClaim = $this->makeClaim($this->makeInvoice(Carbon::parse('2026-01-01')), 500.0);
        $invoice  = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $claim    = $this->makeClaim($invoice, 500.0);
        $this->makePayment(500.0);

        app(AllocateAllCommand::class)->execute($this->account->id, invoiceId: $invoice->id);

        $this->assertSame(500.0, $this->paidOf($claim));
        $this->assertSame(0.0, $this->paidOf($oldClaim));
    }

    public function test_reverse_returns_money_to_balance_and_keeps_record(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1000.0);
        app(AllocateCommand::class)->execute($claim->id, 1000.0);

        app(ReverseAllocationCommand::class)->execute(Allocation::query()->sole()->id);

        $this->assertNotNull(Allocation::query()->sole()->{Allocation::REVERSED_AT});
        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(0.0, (float) $invoice->refresh()->{Invoice::PAID});
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_reverse_is_refused_for_claim_of_closed_period(): void
    {
        $claim = $this->makeClaim($this->makeInvoice(), 1000.0);
        $this->makePayment(1000.0);
        app(AllocateCommand::class)->execute($claim->id, 1000.0);
        $claim->forceFill([Claim::IS_LOCKED => true])->save();

        try {
            app(ReverseAllocationCommand::class)->forClaim($claim->id);
            $this->fail('Ожидался отказ: период начисления закрыт');
        }
        catch (ValidationException) {
        }

        $this->assertNull(Allocation::query()->sole()->{Allocation::REVERSED_AT});
        $this->assertSame(1000.0, $this->paidOf($claim));
    }

    public function test_recalc_does_not_mark_claim_paid_without_money(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $other   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(300.0);

        app(RecalcClaimsPaidCommand::class)->execute($invoice->id);

        $this->assertSame(300.0, $this->paidOf($claim) + $this->paidOf($other));
        $this->assertSame(300.0, (float) Allocation::query()->sum(Allocation::AMOUNT));
        $this->assertSame(300.0, (float) $invoice->refresh()->{Invoice::PAID});
    }

    public function test_recalc_restores_paid_from_allocations(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0, paid: 777.0);

        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, redistribute: false);

        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(0.0, (float) $invoice->refresh()->{Invoice::PAID});
    }

    public function test_recalc_returns_excess_to_balance_when_cost_decreases(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1000.0);
        app(AllocateCommand::class)->execute($claim->id, 1000.0);

        $claim->forceFill([Claim::TARIFF => 600.0])->save();
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, redistribute: false);

        $this->assertSame(600.0, $this->paidOf($claim));
        $this->assertSame(600.0, (float) Allocation::query()->whereNull(Allocation::REVERSED_AT)->sum(Allocation::AMOUNT));
        $this->assertSame(1, Allocation::query()->whereNotNull(Allocation::REVERSED_AT)->count());
        $this->assertSame(400.0, $this->balance());
    }

    public function test_recalc_for_account_pays_invoices_of_open_periods(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1000.0);

        app(RecalcClaimsPaidCommand::class)->executeForAccount($this->account->id);

        $this->assertSame(1000.0, $this->paidOf($claim));
        $this->assertSame(1000.0, (float) $invoice->refresh()->{Invoice::COST});
    }

    public function test_delete_claim_reverses_its_allocations(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 1000.0);
        $this->makePayment(1000.0);
        app(AllocateCommand::class)->execute($claim->id, 1000.0);

        app(DeleteClaimCommand::class)->execute($claim->id);

        $this->assertNull(Claim::query()->find($claim->id));
        $this->assertNotNull(Allocation::query()->sole()->{Allocation::REVERSED_AT});
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_reset_period_reverses_allocations_of_period_only(): void
    {
        $invoice      = $this->makeInvoice(Carbon::parse('2026-01-01'));
        $claim        = $this->makeClaim($invoice, 500.0);
        $otherInvoice = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $otherClaim   = $this->makeClaim($otherInvoice, 500.0);
        $this->makePayment(1000.0);
        app(AllocateAllCommand::class)->execute($this->account->id);

        app(ResetPeriodPaymentsCommand::class)->execute($invoice->{Invoice::PERIOD_ID});

        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(0.0, (float) $invoice->refresh()->{Invoice::PAID});
        $this->assertSame(500.0, $this->paidOf($otherClaim));
        $this->assertSame(500.0, $this->balance());
    }

    public function test_reset_period_console_command_shows_stats_and_resets(): void
    {
        $invoice = $this->makeInvoice();
        $claim   = $this->makeClaim($invoice, 500.0);
        $this->makePayment(500.0);
        app(AllocateAllCommand::class)->execute($this->account->id);
        $periodId = $invoice->{Invoice::PERIOD_ID};

        $this->artisan('billing:period:reset-payments', ['--period' => $periodId])->assertSuccessful();
        $this->assertSame(500.0, $this->paidOf($claim));

        $this->artisan('billing:period:reset-payments', ['--period' => $periodId, '--force' => true])
            ->expectsConfirmation('Сбросить оплаты и сторнировать списания?', 'yes')
            ->assertSuccessful();

        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(500.0, $this->balance());
    }

    private function makeInvoice(?Carbon $periodStart = null, InvoiceTypeEnum $type = InvoiceTypeEnum::REGULAR): Invoice
    {
        $periodStart ??= Carbon::parse('2026-01-01');

        $period = Period::query()->where(Period::START_AT, $periodStart)->first()
            ?? Period::factory()->create([
                Period::START_AT => $periodStart,
                Period::END_AT   => $periodStart->copy()->endOfYear(),
            ]);

        return Invoice::factory()->create([
            Invoice::ACCOUNT_ID => $this->account->id,
            Invoice::PERIOD_ID  => $period->id,
            Invoice::TYPE       => $type->value,
        ]);
    }

    private function makeClaim(
        Invoice         $invoice,
        float           $cost,
        ServiceTypeEnum $serviceType = ServiceTypeEnum::MEMBERSHIP_FEE,
        float           $paid = 0.0,
    ): Claim
    {
        $service = Service::factory()->create([
            Service::PERIOD_ID => $invoice->{Invoice::PERIOD_ID},
            Service::TYPE      => $serviceType->value,
        ]);

        return Claim::factory()->create([
            Claim::INVOICE_ID => $invoice->id,
            Claim::SERVICE_ID => $service->id,
            Claim::TARIFF     => $cost,
            Claim::QUANTITY   => 1,
            Claim::COST       => $cost,
            Claim::PAID       => $paid,
        ]);
    }

    private function makePayment(float $cost, ?Carbon $paidAt = null, bool $verified = true): Payment
    {
        return Payment::factory()->create([
            Payment::INVOICE_ID => null,
            Payment::ACCOUNT_ID => $this->account->id,
            Payment::COST       => $cost,
            Payment::VERIFIED   => $verified,
            Payment::PAID_AT    => $paidAt ?? Carbon::parse('2026-02-01'),
        ]);
    }

    private function paidOf(Claim $claim): float
    {
        return (float) $claim->refresh()->{Claim::PAID};
    }

    private function allocatedFrom(Payment $payment): float
    {
        return (float) Allocation::query()
            ->where(Allocation::PAYMENT_ID, $payment->id)
            ->whereNull(Allocation::REVERSED_AT)
            ->sum(Allocation::AMOUNT);
    }

    private function balance(): float
    {
        return round(app(BalanceService::class)->getBalance($this->account->id), 2);
    }
}
