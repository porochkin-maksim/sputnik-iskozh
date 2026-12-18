<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Account\Account;
use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Period;
use App\Models\Billing\Service;
use App\Models\User;
use App\Repositories\Shared\Cache\CacheLocator;
use Core\App\Billing\Allocation\AllocateCommand;
use Core\App\Billing\Allocation\ReverseAllocationCommand;
use Core\App\Billing\Claim\DeleteClaimCommand;
use Core\App\Billing\Payment\RecordPaymentDebitCommand;
use Core\App\Billing\Period\ClosePeriodCommand;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BillingConcurrencyTest extends TestCase
{
    // Обе сессии должны видеть зафиксированные исходные данные.
    use DatabaseTruncation;

    protected array $exceptTables = ['billing_state'];

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_pending_payment_blocks_competing_writes_and_year_close(): void
    {
        \lc::reset();
        CacheLocator::LocalCache()->dropAll();
        $user = User::factory()->create();
        $account = Account::factory()->create();
        $invoice = Invoice::factory()->create(['account_id' => $account->id]);
        $service = Service::factory()->create([
            'period_id' => $invoice->period_id,
            'type' => ServiceTypeEnum::MEMBERSHIP_FEE->value,
        ]);
        $claim = Claim::factory()->create([
            'invoice_id' => $invoice->id, 'service_id' => $service->id,
            'tariff' => 10, 'quantity' => 1, 'cost' => 10, 'paid' => 0,
        ]);
        $payment = Payment::factory()->create([
            'account_id' => $account->id, 'invoice_id' => null, 'verified' => true, 'cost' => 10,
        ]);
        \App\Repositories\Billing\BillingLedger::receipt($payment);
        app(AllocateCommand::class)->execute($claim->id, 4.0);
        $allocation = Allocation::query()->sole();
        $primary = DB::getDefaultConnection();
        config(['database.connections.competitor' => config("database.connections.{$primary}")]);
        $other = DB::connection('competitor');
        $other->statement('SET SESSION innodb_lock_wait_timeout = 1');

        DB::transaction(function () use ($primary, $claim, $payment, $allocation, $invoice, $user): void {
            app(AllocateCommand::class)->execute($claim->id, 6.0);
            DB::setDefaultConnection('competitor');
            try {
                $this->assertSame(4.0, (float) Claim::findOrFail($claim->id)->paid);
                $writes = [
                    fn() => app(AllocateCommand::class)->execute($claim->id, 6.0),
                    fn() => app(DeleteClaimCommand::class)->execute($claim->id),
                    fn() => app(ReverseAllocationCommand::class)->execute($allocation->id),
                    fn() => app(RecordPaymentDebitCommand::class)->execute($payment->id, 'refund', 6.0, 'R1', 'Возврат', $user->id),
                    fn() => app(ClosePeriodCommand::class)->execute($invoice->period_id, $user->id),
                ];
                foreach ($writes as $write) {
                    try {
                        $write();
                        $this->fail('Конкурирующая запись прошла до фиксации оплаты');
                    } catch (QueryException $exception) {
                        $this->assertSame(1205, $exception->errorInfo[1]);
                        $this->assertStringContainsString('accounts', $exception->getSql());
                        $this->assertSame(0, DB::transactionLevel());
                    }
                }
            } finally {
                DB::setDefaultConnection($primary);
            }
        });

        $this->assertSame(10.0, (float) $other->table('claims')->find($claim->id)->paid);
        $this->assertSame(2, Allocation::query()->whereNull('reversed_at')->count());
        $this->assertSame(0.0, app(BalanceService::class)->getBalance($account->id));
        $this->assertFalse(Period::findOrFail($invoice->period_id)->is_closed);
        app(ClosePeriodCommand::class)->execute($invoice->period_id, $user->id);
        $this->assertTrue(Period::findOrFail($invoice->period_id)->is_closed);
    }
}
