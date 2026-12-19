<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Account\Account;
use App\Models\Billing\Invoice;
use App\Models\Billing\Period;
use Tests\Feature\FeatureTestCase;

class PeriodDataTruncateTest extends FeatureTestCase
{
    public function test_force_deletes_without_confirmation(): void
    {
        $period  = Period::factory()->create();
        $account = Account::factory()->create([Account::ID => 2]);
        $invoice = Invoice::factory()->create([Invoice::PERIOD_ID => $period->id, Invoice::ACCOUNT_ID => $account->id]);

        $this->artisan('billing:period:truncate', [
            '--period'         => (string) $period->id,
            '--force'          => true,
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing(Invoice::TABLE, [Invoice::ID => $invoice->id]);
    }

    public function test_without_force_keeps_data(): void
    {
        $period  = Period::factory()->create();
        $account = Account::factory()->create([Account::ID => 2]);
        $invoice = Invoice::factory()->create([Invoice::PERIOD_ID => $period->id, Invoice::ACCOUNT_ID => $account->id]);

        $this->artisan('billing:period:truncate', [
            '--period'         => (string) $period->id,
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas(Invoice::TABLE, [Invoice::ID => $invoice->id]);
    }
}
