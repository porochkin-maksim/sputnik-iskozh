<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Period;
use App\Models\Billing\Transaction;
use Core\Domains\Billing\Transaction\TransactionRepositoryInterface;
use Tests\Feature\FeatureTestCase;

/**
 * Закрытие периода замораживает только списания на начисления этого периода.
 * Остаток на балансе к периоду не относится и должен оставаться доступным.
 */
class TransactionLockByPeriodTest extends FeatureTestCase
{
    public function test_locks_only_allocations_to_claims_of_closed_period(): void
    {
        $closedInvoice = Invoice::factory()->create([Invoice::PERIOD_ID => Period::factory()->create()->id]);
        $openInvoice   = Invoice::factory()->create([Invoice::PERIOD_ID => Period::factory()->create()->id]);

        $payment = Payment::factory()->create([Payment::INVOICE_ID => $closedInvoice->id, Payment::COST => 3000]);

        $closedClaim = Claim::factory()->create([Claim::INVOICE_ID => $closedInvoice->id]);
        $openClaim   = Claim::factory()->create([Claim::INVOICE_ID => $openInvoice->id]);

        $toClosedClaim = $this->tx($payment->id, $closedClaim->id);
        $balance       = $this->tx($payment->id, null);
        $toOpenClaim   = $this->tx($payment->id, $openClaim->id);

        app(TransactionRepositoryInterface::class)->lockByPeriodId($closedInvoice->{Invoice::PERIOD_ID});

        $this->assertTrue($this->isLocked($toClosedClaim));
        $this->assertFalse($this->isLocked($balance), 'остаток на балансе не должен блокироваться');
        $this->assertFalse($this->isLocked($toOpenClaim), 'списание на начисление открытого периода не должно блокироваться');
    }

    private function tx(int $paymentId, ?int $claimId): int
    {
        return Transaction::query()->forceCreate([
            Transaction::PAYMENT_ID => $paymentId,
            Transaction::CLAIM_ID   => $claimId,
            Transaction::COST       => 1000,
        ])->id;
    }

    private function isLocked(int $txId): bool
    {
        return (bool) Transaction::query()->whereKey($txId)->value(Transaction::IS_LOCKED);
    }
}
