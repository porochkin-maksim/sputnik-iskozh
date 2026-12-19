<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\Access\RoleToPermissions;
use App\Models\Account\Account;
use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Period;
use App\Models\Billing\Service;
use App\Models\Billing\Transaction;
use App\Models\User;
use App\Resources\RouteNames;
use Carbon\Carbon;
use Core\Domains\Access\PermissionEnum;
use Core\App\Billing\Allocation\AllocateAllCommand;
use Core\App\Billing\Allocation\AllocateCommand;
use Core\App\Billing\Allocation\ReverseAllocationCommand;
use Core\App\Billing\Claim\DeleteClaimCommand;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\App\Billing\Payment\ResetPeriodPaymentsCommand;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Domains\User\UserIdEnum;
use Core\Exceptions\ValidationException;
use Core\App\Billing\Payment\SaveImportPaymentsCommand;
use Core\App\Billing\Payment\SaveImportPaymentsInput;
use Core\Domains\Billing\Events\ImportPaymentData;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;
use Tests\Feature\WithAdminAccess;

/**
 * Сценарии этапа 3 на настоящей базе: деньги лежат на балансе лицевого счёта,
 * списания — неизменяемые записи, `paid` — сумма действующих списаний.
 */
class AllocationFlowTest extends FeatureTestCase
{
    use WithAdminAccess;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = Account::factory()->create();
    }

    public function test_batch_balances_match_single_accounts_in_three_queries(): void
    {
        $first = $this->account->id;
        $this->makePayment(10.12);
        $this->makePayment(0.01);
        $this->makePayment(50.0, verified: false);
        app(AllocateCommand::class)->execute($this->makeClaim($this->makeInvoice(), 10.12)->id, 10.12);
        $this->account = Account::factory()->create();
        $second = $this->account->id;
        $this->makePayment(2.34);
        $empty = Account::factory()->create()->id;
        $service = app(BalanceService::class);
        $this->assertSame([], $service->getBalances([]));
        $connection = Payment::query()->getConnection();
        $connection->enableQueryLog();
        try {
            $before = count($connection->getQueryLog());
            $balances = $service->getBalances([$first, $second, $empty]);
            $this->assertCount($before + 3, $connection->getQueryLog());
        } finally {
            $connection->disableQueryLog();
        }
        $this->assertSame([$first => 0.01, $second => 2.34, $empty => 0.0], $balances);
        foreach ($balances as $id => $balance) {
            $this->assertSame($service->getBalance($id), $balance);
        }
    }

    public function test_payment_card_corrections_preserve_money_and_reject_replays(): void
    {
        if (User::query()->find(UserIdEnum::OWNER) === null) {
            User::factory()->create(['id' => UserIdEnum::OWNER]);
        }
        $admin = $this->createAdminUser();
        $this->grantPermission($admin, PermissionEnum::ADMIN_ACCESS);
        $invoice = $this->makeInvoice();
        $source = $this->makeClaim($invoice, 40.0);
        $target = $this->makeClaim($invoice, 50.0);
        $payment = $this->makePayment(100.0);
        \App\Repositories\Billing\BillingLedger::receipt($payment);
        app(AllocateCommand::class)->execute($source->id, 40.0);
        $allocation = Allocation::query()->sole();
        $view = route(RouteNames::ADMIN_PAYMENT_MANAGE_VIEW, $payment->id);
        $correction = route(RouteNames::ADMIN_PAYMENT_MANAGE_CORRECTION, $payment->id);
        $move = ['kind' => 'reallocate', 'allocationId' => $allocation->id, 'targetId' => $target->id, 'reason' => 'Исправление'];

        $this->actingAs($admin);
        \lc::reset();
        $this->getJson($view)
            ->assertOk()->assertJsonPath('billing.free', 6000)->assertJsonPath('billing.allocated', 4000)
            ->assertJsonPath('billing.events.1.canCorrect', false);
        $this->postJson($correction, $move)->assertForbidden();

        $this->grantPermission($admin, PermissionEnum::PAYMENTS_EDIT);

        $other = $this->makePayment(1.0);
        \App\Repositories\Billing\BillingLedger::receipt($other);
        $this->postJson(route(RouteNames::ADMIN_PAYMENT_MANAGE_CORRECTION, $other->id), $move)->assertUnprocessable();
        $smallTarget = $this->makeClaim($invoice, 39.99);
        $this->postJson($correction, array_replace($move, ['targetId' => $smallTarget->id]))->assertUnprocessable();
        $this->assertNull($allocation->refresh()->reversed_at);
        $this->getJson($view)->assertOk()->assertJsonCount(2, 'billing.events');
        $this->postJson($correction, $move)->assertOk();
        $this->artisan('billing:reconcile')->assertSuccessful();
        $this->postJson($correction, $move)->assertUnprocessable();
        $history = $this->getJson($view)->assertOk()
            ->assertJsonPath('billing.free', 6000)
            ->assertJsonPath('billing.events.2.reason', 'Исправление')
            ->assertJsonPath('billing.events.2.actorId', $admin->id)
            ->json('billing.events');
        $this->assertSame($history[1]['id'], $history[2]['originalId']);
        $this->assertSame($history[2]['group'], $history[3]['group']);

        $refund = ['kind' => 'refund', 'amount' => 6001, 'expectedFree' => 6000, 'reference' => 'R-1', 'reason' => 'Возврат'];
        $this->postJson($correction, $refund)->assertUnprocessable();
        $refund['amount'] = 5000;
        $this->postJson($correction, array_replace($refund, ['expectedFree' => 5900]))->assertUnprocessable();
        $this->postJson($correction, $refund)->assertOk();
        $this->artisan('billing:reconcile')->assertSuccessful();
        $service = app(BalanceService::class);
        $this->assertSame($service->getBalance($this->account->id), $service->getBalances([$this->account->id])[$this->account->id]);
        $this->postJson($correction, array_replace($refund, ['expectedFree' => 1000, 'amount' => 500]))->assertUnprocessable();
        $reverse = ['kind' => 'reversal', 'allocationId' => $history[3]['allocationId'], 'reason' => 'Освобождение'];
        $this->postJson($correction, $reverse)->assertOk();
        $this->postJson($correction, $reverse)->assertUnprocessable();
        $this->getJson($view)->assertOk()
            ->assertJsonPath('billing.free', 5000)->assertJsonPath('billing.debited', 5000)
            ->assertJsonPath('billing.allocated', 0)->assertJsonPath('billing.events.4.reference', 'R-1');
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public static function cashRoundingCases(): array
    {
        return [
            'вниз' => [1049, 10, '-0.49'],
            'вверх' => [1050, 11, '0.50'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cashRoundingCases')]
    public function test_cash_rounding_in_receipt_export_and_year_close(int $original, int $cash, string $adjustment): void
    {
        $user = User::factory()->create();
        $invoice = $this->makeInvoice();
        $this->makeClaim($invoice, Kopecks::rubles($original));
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, false);
        app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class)
            ->execute($this->account->id, $cash, [], $user->id, $invoice->id, $original);

        $this->assertSettledDocuments($invoice, $original, $cash, $adjustment);

        app(\Core\App\Billing\Period\ClosePeriodCommand::class)->execute($invoice->period_id, $user->id);
        $this->assertTrue(Period::findOrFail($invoice->period_id)->is_closed);
        $this->assertDatabaseCount('claims', 1);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_legacy_rounding_in_receipt_and_export(): void
    {
        $invoice = $this->makeInvoice();
        $this->makeClaim($invoice, 10.50, paid: 10.50);
        $invoice->update(['cost' => 11, 'rounding' => 0.50, 'paid' => 10.50]);
        $this->assertSettledDocuments($invoice, 1050, 10.50, null);
    }

    private function assertSettledDocuments(Invoice $invoice, int $original, float $cash, ?string $adjustment): void
    {
        $entity = app(\Core\Domains\Billing\Invoice\InvoiceService::class)->getById($invoice->id);
        $entity->setClaims(app(\Core\Domains\Billing\Claim\ClaimService::class)->getByInvoiceIdSorted($invoice->id));
        $html = view('exports.documents.receipt.receipt', [
            'invoice'       => $entity,
            'sntAccounting' => new \Core\Domains\Option\Models\DataDTO\SntAccounting(),
            'chairmanInfo'  => new \Core\Domains\Option\Models\DataDTO\ChairmanInfo(),
        ])->render();
        $receipt = preg_replace('/\s+/', ' ', strip_tags($html));
        if ($adjustment !== null) {
            $this->assertStringContainsString("Округление наличных {$adjustment}", $receipt);
        } else {
            $this->assertStringNotContainsString('Округление наличных', $receipt);
        }
        $total = number_format($cash, 2);
        $this->assertStringContainsString("Итого {$total} {$total} 0.00", $receipt);
        $this->assertStringContainsString('Итого к оплате: 0.00', $receipt);

        $export = new \App\Exports\InvoicesExport\InvoicesExport(
            new \Core\Domains\Billing\Invoice\InvoiceCollection([$entity]),
        );
        $file = tmpfile();
        fwrite($file, \Maatwebsite\Excel\Facades\Excel::raw($export, 'Xlsx'));
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(stream_get_meta_data($file)['uri']);
        fclose($file);
        $this->assertEquals($cash, $book->getSheet(0)->getCell('D4')->getValue());
        $this->assertEquals($cash, $book->getSheet(1)->getCell('E2')->getValue());
        $this->assertEquals($cash, $book->getSheet(2)->getCell('H2')->getValue());
        $this->assertEquals(Kopecks::rubles($original), $book->getSheet(3)->getCell('H2')->getValue());
        $this->assertEquals($cash, $book->getSheet(3)->getCell('I2')->getValue());
        $this->assertEquals((float) $adjustment, $book->getSheet(2)->getCell('L3')->getValue());
        $this->assertEquals((float) $adjustment, $book->getSheet(3)->getCell('K2')->getValue());
        foreach (['F4', 'G2', 'I2', 'J2'] as $index => $cell) {
            $value = $book->getSheet($index)->getCell($cell)->getValue();
            $this->assertTrue($value === 0 || $value === 0.0, "Ожидался числовой ноль в {$cell}");
        }
    }

    public function test_cash_rounding_and_cancellation(): void
    {
        $user = $this->createAdminUser();
        $user->accounts()->attach($this->account->id);
        $this->grantPermission($user, PermissionEnum::ADMIN_ACCESS);
        $this->grantPermission($user, PermissionEnum::PAYMENTS_EDIT);
        $this->grantPermission($user, PermissionEnum::TREASURY_ACCESS);
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 1234.57);
        $recalc = app(RecalcClaimsPaidCommand::class);
        $recalc->execute($invoice->id, false);
        $this->assertSame(1234.57, (float) $invoice->refresh()->cost);
        $payment = app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class)
            ->execute($this->account->id, 1235, [], $user->id, $invoice->id, 123457);
        $recalc->execute($invoice->id);
        $this->assertSame(1234.57, (float) $claim->refresh()->cost);
        $this->assertSame(1235.0, $this->paidOf($claim));
        $this->assertSame(1235.0, (float) $invoice->refresh()->cost);
        $this->assertSame(0.0, $this->balance());
        $this->assertDatabaseHas('billing_events', ['kind' => 'cash_rounding', 'amount' => 0.43, 'actor_id' => $user->id]);
        $this->artisan('billing:reconcile')->assertSuccessful();
        app(ReverseAllocationCommand::class)->forClaim($claim->id, $user->id);
        $this->artisan('billing:reconcile')->assertSuccessful();
        $view = route(RouteNames::ADMIN_PAYMENT_MANAGE_VIEW, $payment);
        $correction = route(RouteNames::ADMIN_PAYMENT_MANAGE_CORRECTION, $payment);
        $this->actingAs($user);
        \lc::reset();
        $balance = $this->getJson($view)->assertOk()
            ->assertJsonPath('billing.roundingCancellation.invoiceId', $invoice->id)
            ->assertJsonPath('billing.roundingCancellation.rounding', 43)
            ->assertJsonPath('billing.roundingCancellation.remaining', 123457)
            ->json('billing.free');
        $adminBalance = $this->getJson(route(RouteNames::ADMIN_PAYMENT_MANAGE_ACCOUNT_BALANCE, $this->account->id))
            ->assertOk()->json('balance');
        $profileBalance = $this->getJson(route(RouteNames::PROFILE_PAYMENTS_LIST))->assertOk()->json('balance');
        $treasuryAccounts = $this->postJson(route(RouteNames::TREASURY_SEARCH), ['query' => $this->account->number])
            ->assertOk()->json('accounts');
        $treasuryAccount = collect($treasuryAccounts)->firstWhere('id', $this->account->id);
        $this->assertNotNull($treasuryAccount);
        $this->assertSame(123500, $balance);
        $this->assertSame($balance, Kopecks::from((float) $adminBalance));
        $this->assertSame($balance, Kopecks::from((float) $profileBalance));
        $this->assertSame($balance, Kopecks::from((float) $treasuryAccount['balance']));
        $cancellation = [
            'kind' => 'cancellation', 'amount' => 123500, 'expectedFree' => $balance,
            'reference' => 'cash-1', 'reason' => 'Ошибка',
        ];
        $this->postJson($correction, $cancellation)->assertOk();
        $this->postJson($correction, $cancellation)->assertUnprocessable();
        $this->getJson($view)->assertOk()
            ->assertJsonPath('billing.free', Kopecks::from($this->balance()))
            ->assertJsonPath('billing.roundingCancellation', null);
        $this->assertSame(1234.57, (float) $invoice->refresh()->cost);
        $this->assertSame(0.0, (float) $claim->refresh()->cash_rounding);
        $this->assertSame(0.0, $this->balance());
        $this->assertDatabaseHas('billing_events', ['kind' => 'rounding_reversal', 'amount' => -0.43]);
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public function test_cash_rounding_after_balance_and_stale_preview(): void
    {
        $user = \App\Models\User::factory()->create();
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 1234.57);
        $other = $this->makeClaim($invoice, 10);
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, false);
        $this->makePayment(100.20);
        $cash = app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class);
        try {
            $cash->execute($this->account->id, 1144, [], $user->id, $invoice->id, 114438);
            $this->fail('Устаревший расчёт принят');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 1);
        }
        $cash->execute($this->account->id, 1144, [], $user->id, $invoice->id, 114437);
        $this->assertSame(1234.20, $this->paidOf($claim));
        $this->assertSame(10.0, $this->paidOf($other));
        $this->assertSame(-0.37, (float) $invoice->refresh()->rounding);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_legacy_rounding_is_preserved_and_not_charged_twice(): void
    {
        $user = \App\Models\User::factory()->create();
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 10.50);
        $invoice->update(['cost' => 11, 'rounding' => 0.50]);
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, false);
        $service = app(\Core\Domains\Billing\Invoice\InvoiceService::class);
        $this->assertSame(10.50, $service->getById($invoice->id)->getDelta());
        $cash = app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class);
        $cash->execute($this->account->id, 11, [], $user->id, $invoice->id, 1050);
        $this->assertSame(11.0, $this->paidOf($claim));
        $this->assertSame(0.0, $service->getById($invoice->id)->getDelta());
        try {
            $cash->execute($this->account->id, 11, [], $user->id, $invoice->id, 1050);
            $this->fail('Повторное округление принято');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 1);
        }
    }

    public function test_missing_kopeck_rolls_back_all_writes(): void
    {
        $claim = $this->makeClaim($this->makeInvoice(), 2.0);
        $this->makePayment(1.13);
        try {
            app(AllocateCommand::class)->execute($claim->id, 1.14);
            $this->fail('Списание должно было откатиться');
        } catch (ValidationException) {
            $this->assertDatabaseCount('billing_allocations', 0);
            $this->assertDatabaseCount('billing_events', 0);
            $this->assertSame(0.0, $this->paidOf($claim));
            $this->assertSame(1.13, $this->balance());
        }
    }

    public function test_fractional_claim_survives_repeated_recalculation(): void
    {
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 1.0);
        $claim->update(['tariff' => 1.005001, 'quantity' => 1.750001]);
        for ($i = 0; $i < 2; $i++) {
            app(RecalcClaimsPaidCommand::class)->execute($invoice->id);
            $this->assertSame(1.005001, $claim->refresh()->tariff);
            $this->assertSame(1.750001, $claim->quantity);
            $this->assertSame(1.76, $claim->cost);
            $this->assertSame(1.76, $invoice->refresh()->cost);
        }
    }

    public function test_zero_quantity_and_last_kopeck(): void
    {
        $invoice = $this->makeInvoice();
        $zero = $this->makeClaim($invoice, 300.0);
        $zero->update(['quantity' => 0]);
        $first = $this->makeClaim($invoice, 1.12);
        $last = $this->makeClaim($invoice, 0.01);
        $this->makePayment(1.13);
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id);
        $this->assertSame(0.0, (float) $zero->refresh()->cost);
        $this->assertSame(1.12, $this->paidOf($first));
        $this->assertSame(0.01, $this->paidOf($last));
    }

    public function test_cancelled_bank_receipt_can_be_reissued_once_on_another_account(): void
    {
        if (!User::query()->find(UserIdEnum::OWNER)) {
            User::factory()->create(['id' => UserIdEnum::OWNER]);
        }
        $admin = $this->createAdminUser();
        $this->grantPermission($admin, PermissionEnum::ADMIN_ACCESS);
        $this->grantPermission($admin, PermissionEnum::PAYMENTS_EDIT);
        $source = $this->makeInvoice();
        $input = new SaveImportPaymentsInput([
            new ImportPaymentData($source->id, 70.01, $this->account->id, 'Банк', 'bank', '001', '42', '2026-01-03'),
        ]);
        $import = app(SaveImportPaymentsCommand::class);
        $import->execute($input);
        $original = Payment::query()->sole();
        $document = [
            'payment_id' => $original->id, 'direction' => 'income', 'basis' => 'bank', 'cost' => 70.01,
            'odata_status' => PaymentExportStatusEnum::EXPORTED->value, 'odata_ref_key' => 'export-42',
        ];
        DB::table('payment_odata_documents')->insert($document);
        $this->account = Account::factory()->create();
        $target = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $claim = $this->makeClaim($target, 70.0, ServiceTypeEnum::DEBT);
        $url = route(RouteNames::ADMIN_PAYMENT_MANAGE_CORRECTION, $original->id);
        $data = [
            'kind' => 'reissue', 'invoiceId' => $target->id, 'number' => $this->account->number,
            'reason' => 'Ошибочный участок',
        ];
        $this->actingAs($admin);
        \lc::reset();
        $this->postJson($url, $data)->assertUnprocessable();
        $cancel = [
            'kind' => 'cancellation', 'amount' => 7001, 'expectedFree' => 7001,
            'reason' => 'Ошибочный участок', 'reference' => 'cancel-42',
        ];
        Period::query()->whereKey($source->period_id)->update(['is_closed' => true]);
        $this->postJson($url, $cancel)->assertUnprocessable();
        Period::query()->whereKey($source->period_id)->update(['is_closed' => false]);
        $this->postJson($url, $cancel)->assertOk();
        $this->postJson($url, ['number' => 'wrong'] + $data)->assertUnprocessable();
        foreach ([$source, $target] as $invoice) {
            Period::query()->whereKey($invoice->period_id)->update(['is_closed' => true]);
            $this->postJson($url, $data)->assertUnprocessable();
            Period::query()->whereKey($invoice->period_id)->update(['is_closed' => false]);
        }
        $this->assertDatabaseCount('payments', 1);
        $this->postJson($url, array_replace($data, ['expectedCost' => 7000, 'expectedFree' => 0]))->assertUnprocessable();
        $this->postJson($url, array_replace($data, ['expectedCost' => 7001, 'expectedFree' => 1]))->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->postJson($url, array_replace($data, ['expectedCost' => 7001, 'expectedFree' => 0]))->assertOk();
        $this->postJson($url, $data)->assertUnprocessable();
        $import->execute($input);
        $this->assertDatabaseCount('payments', 2);
        $replacement = Payment::query()->where('source_key', 'reissue:' . $original->id)->sole();
        $this->assertSame(70.0, $this->paidOf($claim));
        $this->assertSame(0.01, $this->balance());
        $this->assertSame(0.0, app(BalanceService::class)->getBalance($source->account_id));
        $this->assertDatabaseHas('payment_odata_documents', $document);
        $this->assertDatabaseHas('billing_events', ['payment_id' => $original->id, 'kind' => 'cancellation']);
        $this->assertDatabaseHas('billing_events', [
            'payment_id' => $replacement->id, 'kind' => 'receipt', 'actor_id' => $admin->id,
            'amount' => 70.01, 'reason' => $data['reason'], 'accounting_date' => now()->toDateString(),
        ]);
        $this->getJson(route(RouteNames::ADMIN_PAYMENT_MANAGE_VIEW, $original->id))
            ->assertJsonPath('billing.replacementId', $replacement->id)->assertJsonPath('billing.canReissue', false);
        $this->getJson(route(RouteNames::ADMIN_PAYMENT_MANAGE_VIEW, $replacement->id))
            ->assertJsonPath('billing.originalPaymentId', $original->id);
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public function test_bank_replay_keeps_original_date_and_one_receipt(): void
    {
        $invoice = $this->makeInvoice();
        $this->makeClaim($invoice, 50.0);
        $row = new \Core\Domains\Billing\Events\ImportPaymentData(
            $invoice->id, 70.0, $this->account->id, 'Банк', 'bank', '001', '42', '2026-01-03',
        );
        $input = new \Core\App\Billing\Payment\SaveImportPaymentsInput([$row]);
        $command = app(\Core\App\Billing\Payment\SaveImportPaymentsCommand::class);
        $command->execute($input);
        $command->execute($input);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('billing_events', ['kind' => 'receipt', 'accounting_date' => '2026-01-03']);
        $this->assertSame(20.0, $this->balance());
        $user = \App\Models\User::factory()->create();
        $debit = app(\Core\App\Billing\Payment\RecordPaymentDebitCommand::class);
        $payment = Payment::query()->sole();
        $debit->execute($payment->id, 'refund', 10.0, 'bank-123', 'Возврат переплаты', $user->id);
        $this->assertSame(10.0, $this->balance());
        $this->assertSame(70.0, $payment->refresh()->cost);
        try {
            $debit->execute($payment->id, 'refund', 10.01, 'bank-124', 'Сверх остатка', $user->id);
            $this->fail('Возврат сверх остатка должен быть отклонён');
        } catch (ValidationException) {
            $this->assertSame(10.0, $this->balance());
        }
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    #[\PHPUnit\Framework\Attributes\TestWith([199.0, 101.0])]
    #[\PHPUnit\Framework\Attributes\TestWith([299.99, 0.01])]
    public function test_two_transfers_preserve_exact_debt(float $paid, float $expectedDebt): void
    {
        $first = $this->makeInvoice();
        $second = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $third = $this->makeInvoice(Carbon::parse('2028-01-01'));
        foreach ([$first, $second, $third] as $invoice) {
            $invoice->update(['service_id' => null]);
            Service::factory()->create(['period_id' => $invoice->period_id, 'type' => ServiceTypeEnum::DEBT->value]);
        }
        $claim = $this->makeClaim($first, 300.0);
        $this->makePayment($paid);
        app(AllocateCommand::class)->execute($claim->id, $paid);
        $user = \App\Models\User::factory()->create();
        foreach ([$first, $second] as $invoice) {
            app(\Core\App\Billing\Period\ClosePeriodCommand::class)->execute($invoice->period_id, $user->id);
        }
        app(RecalcClaimsPaidCommand::class)->execute($third->id);
        $debt = Claim::query()->where('invoice_id', $third->id)->sole();
        $this->assertSame($expectedDebt, (float) $debt->cost);
        $this->assertSame($claim->service_id, $debt->original_service_id);
    }

    public function test_reallocation_keeps_payment_and_reverses_original_dimensions_in_current_month(): void
    {
        $this->travelTo(Carbon::parse('2026-01-15'));
        $invoice = $this->makeInvoice();
        $fee = $this->makeClaim($invoice, 6000.0);
        $electric = $this->makeClaim($invoice, 3000.0, ServiceTypeEnum::ELECTRIC_TARIFF);
        $roads = $this->makeClaim($invoice, 1000.0, ServiceTypeEnum::TARGET_FEE);
        $payment = $this->makePayment(10000.0, Carbon::now());
        $allocate = app(AllocateCommand::class);
        $allocate->execute($fee->id, 6000.0);
        $allocate->execute($electric->id, 3000.0);
        $original = Allocation::query()->where('claim_id', $electric->id)->sole();
        $this->travelTo(Carbon::parse('2026-02-15'));
        $user = \App\Models\User::factory()->create();
        $move = app(\Core\App\Billing\Allocation\ReallocateCommand::class);
        try {
            $move->execute($original->id, $roads->id, 'Превышение лимита', $user->id);
            $this->fail('Нельзя перенести 3000 на начисление 1000');
        } catch (ValidationException) {
            $this->assertNull($original->refresh()->reversed_at);
            $this->assertDatabaseCount('billing_events', 2);
        }
        app(ReverseAllocationCommand::class)->execute($original->id, $user->id);
        $allocate->execute($electric->id, 2000.0);
        $allocate->execute($roads->id, 1000.0);
        $this->assertSame(1000.0, $this->balance());
        $this->assertSame(9000.0, $this->allocatedFrom($payment));
        $this->assertDatabaseHas('billing_events', ['kind' => 'reversal', 'amount' => -3000, 'accounting_date' => '2026-02-15']);
        $this->assertDatabaseHas('billing_events', ['kind' => 'allocation', 'amount' => 2000, 'accounting_date' => '2026-02-15']);
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('billing:turnover', ['month' => '2026-02']));
        $this->assertStringContainsString('-1000.00', \Illuminate\Support\Facades\Artisan::output());
        $other = $this->makeClaim($invoice, 1000.0, ServiceTypeEnum::OTHER);
        $source = Allocation::query()->where('claim_id', $roads->id)->sole();
        $moved = $move->execute($source->id, $other->id, 'Исправление услуги', $user->id);
        $this->assertSame($payment->id, $moved->getPaymentId());
        $events = \Illuminate\Support\Facades\DB::table('billing_events')->where('reason', 'Исправление услуги')->get();
        $this->assertCount(2, $events);
        $this->assertSame($events[0]->group_id, $events[1]->group_id);
        $this->assertSame(1000.0, $this->balance());
    }

    public function test_closing_without_debt_service_rolls_back(): void
    {
        $invoice = $this->makeInvoice();
        $this->makeInvoice(Carbon::parse('2027-01-01'));
        $this->makeClaim($invoice, 0.01);
        $user = \App\Models\User::factory()->create();
        Service::query()->where('type', ServiceTypeEnum::DEBT->value)->update(['type' => ServiceTypeEnum::OTHER->value]);
        try {
            app(\Core\App\Billing\Period\ClosePeriodCommand::class)->execute($invoice->period_id, $user->id);
            $this->fail('Отсутствие услуги DEBT должно остановить закрытие');
        } catch (ValidationException) {
            $this->assertDatabaseHas('periods', ['id' => $invoice->period_id, 'is_closed' => false]);
            $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'is_locked' => false]);
            $this->assertDatabaseCount('claims', 1);
        }
    }

    public function test_cash_receipt_and_multiple_allocations_rollback_together(): void
    {
        $invoice = $this->makeInvoice();
        $first = $this->makeClaim($invoice, 100.57);
        $last = $this->makeClaim($invoice, 0.43);
        $user = \App\Models\User::factory()->create();
        $command = app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class);
        $rows = [['claim_id' => $first->id, 'amount' => 100.57], ['claim_id' => $last->id, 'amount' => 0.44]];
        try {
            $command->execute($this->account->id, 101.0, $rows, $user->id);
            $this->fail('Операция должна была откатиться');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payments', 0);
            $this->assertDatabaseCount('billing_events', 0);
            $this->assertSame(0.0, $this->paidOf($first));
        }
        $rows[1]['amount'] = 0.43;
        $command->execute($this->account->id, 101.0, $rows, $user->id);
        $this->assertSame(0.0, $this->balance());
        $this->assertDatabaseCount('billing_events', 3);
    }

    public function test_monthly_preview_balances_receipts_and_later_reversals(): void
    {
        $this->travelTo(Carbon::parse('2026-01-10'));
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 3000.0, ServiceTypeEnum::ELECTRIC_TARIFF);
        $user = \App\Models\User::factory()->create();
        app(\Core\App\Billing\Payment\TreasuryPaymentCommand::class)->execute(
            $this->account->id, 4000.0, [['claim_id' => $claim->id, 'amount' => 3000.0]], $user->id,
        );
        $preview = static function (string $month): array {
            \Illuminate\Support\Facades\Artisan::call('billing:preview-month', ['month' => $month]);

            return json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        };
        $january = $preview('2026-01');
        $this->assertSame(100000, $january['accounts'][$this->account->id]['closing']);
        $this->travelTo(Carbon::parse('2026-02-10'));
        app(ReverseAllocationCommand::class)->execute(Allocation::query()->sole()->id, $user->id);
        $this->assertSame($january['sha256'], $preview('2026-01')['sha256']);
        $february = $preview('2026-02');
        $this->assertSame(100000, $february['accounts'][$this->account->id]['opening']);
        $this->assertSame(400000, $february['accounts'][$this->account->id]['closing']);
        $this->assertSame(-300000, $february['distributions'][0]['amount']);
        $this->assertSame([], $february['receipts_and_debits']);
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

    public static function selectedInvoicePayments(): array
    {
        return [
            'последняя копейка' => [50001, 1, 0],
            'частичная оплата' => [120000, 70000, 0],
            'переплата' => [150001, 100000, 1],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('selectedInvoicePayments')]
    public function test_selected_invoice_respects_older_debt_after_manual_reversal(int $amount, int $paid, int $free): void
    {
        $selected = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $current = $this->makeClaim($selected, 1000.0);
        $debt = $this->makeClaim($this->makeInvoice(), 500.0, ServiceTypeEnum::DEBT);
        $payment = $this->makePayment(Kopecks::rubles($amount));
        $payment->update([Payment::INVOICE_ID => $selected->id]);
        \App\Repositories\Billing\BillingLedger::receipt($payment);

        $recalc = app(RecalcClaimsPaidCommand::class);
        $recalc->execute($selected->id);
        $this->assertSame(500.0, $this->paidOf($debt));
        $this->assertSame($paid, Kopecks::from($this->paidOf($current)));
        $this->assertSame($free, Kopecks::from($this->balance()));
        $this->artisan('billing:reconcile')->assertSuccessful();

        $original = Allocation::query()->where(Allocation::CLAIM_ID, $debt->id)->sole();
        app(ReverseAllocationCommand::class)->execute($original->id, User::factory()->create()->id, $payment->id, 'Проверка долга');
        $this->assertSame(0.0, $this->paidOf($debt));
        $this->assertSame(50000 + $free, Kopecks::from($this->balance()));
        $this->artisan('billing:reconcile')->assertSuccessful();

        $recalc->execute($selected->id);
        $this->artisan('billing:reconcile')->assertSuccessful();
        $recalc->execute($selected->id);
        $this->assertNotNull($original->refresh()->reversed_at);
        $this->assertSame(3, Allocation::query()->count());
        $this->assertSame(500.0, $this->paidOf($debt));
        $this->assertSame($paid, Kopecks::from($this->paidOf($current)));
        $this->assertSame($free, Kopecks::from($this->balance()));
        $this->artisan('billing:reconcile')->assertSuccessful();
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

    public function test_allocate_all_keeps_fifo_and_query_count_on_long_payment_histories(): void
    {
        $connection = Payment::query()->getConnection();
        $command = app(AllocateAllCommand::class);
        $counts = [];
        foreach ([10, 1000] as $size) {
            $this->account = Account::factory()->create();
            $invoice = $this->makeInvoice();
            $paid = $this->makeClaim($invoice, $size, paid: $size);
            $history = [];
            for ($i = 0; $i < $size; ++$i) {
                $history[] = [
                    Allocation::ACCOUNT_ID => $this->account->id,
                    Allocation::PAYMENT_ID => $this->makePayment(1.0)->id,
                    Allocation::CLAIM_ID   => $paid->id,
                    Allocation::CLAIM_NAME => 'Оплачено',
                    Allocation::SERVICE_ID => $paid->{Claim::SERVICE_ID},
                    Allocation::AMOUNT     => 1,
                    Allocation::CREATED_AT => now(),
                ];
            }
            Allocation::query()->insert($history);
            $later = $this->makePayment(2.02, Carbon::parse('2026-03-01'));
            $first = $this->makePayment(1.01);
            $new = $this->makeClaim($invoice, 1.02);
            $old = $this->makeClaim($this->makeInvoice(Carbon::parse('2025-01-01')), 2.0);
            $connection->enableQueryLog();
            try {
                $before = count($connection->getQueryLog());
                $start = hrtime(true);
                $command->execute($this->account->id);
                $elapsed = (hrtime(true) - $start) / 1e6;
                $counts[$size] = count($connection->getQueryLog()) - $before;
                if (getenv('BILLING_BENCHMARK')) {
                    fprintf(STDERR, "%d payments: %d SQL, %.2f ms\n", $size, $counts[$size], $elapsed);
                }
            } finally {
                $connection->disableQueryLog();
            }
            $command->execute($this->account->id);
            $rows = Allocation::query()->whereIn(Allocation::CLAIM_ID, [$old->id, $new->id])->orderBy(Allocation::ID)->get();
            $this->assertSame([
                [$old->id, $first->id, 101],
                [$old->id, $later->id, 99],
                [$new->id, $later->id, 102],
            ], $rows->map(static fn(Allocation $row): array => [
                $row->claim_id, $row->payment_id, Kopecks::from($row->amount),
            ])->all());
            $this->assertSame(0.01, $this->balance());
        }
        $this->assertSame($counts[10], $counts[1000]);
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

    public function test_cost_reduction_preserves_source_before_fifo_uses_backdated_payment(): void
    {
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 10.0);
        $original = $this->makePayment(10.0);
        app(AllocateCommand::class)->execute($claim->id, 10.0);

        $backdated = $this->makePayment(2.0, Carbon::parse('2026-01-01'));
        $claim->forceFill([Claim::TARIFF => 6.01])->save();
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, redistribute: false);

        $this->assertSame(6.01, $this->allocatedFrom($original));
        $this->assertSame(0.0, $this->allocatedFrom($backdated));
        $this->assertSame(5.99, $this->balance());

        $next = $this->makeClaim($invoice, 2.01);
        app(AllocateAllCommand::class)->execute($this->account->id);
        app(AllocateAllCommand::class)->execute($this->account->id);

        $this->assertSame(6.01, $this->paidOf($claim));
        $this->assertSame(2.01, $this->paidOf($next));
        $this->assertSame(2.0, $this->allocatedFrom($backdated));
        $this->assertSame(6.02, $this->allocatedFrom($original));
        $this->assertSame(3.98, $this->balance());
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

    public function test_stale_payment_cannot_overwrite_or_delete_confirmed_receipt(): void
    {
        $payment = $this->makePayment(10.0, verified: false);
        $service = app(\Core\Domains\Billing\Payment\PaymentService::class);
        $stale = $service->getById($payment->id);
        $service->save((clone $stale)->setVerified(true));
        $this->assertWriteRejected(fn() => $service->save($stale->setCost(5.0)));
        $this->assertWriteRejected(fn() => $service->deleteById($payment->id));
        $this->assertTrue($payment->refresh()->verified);
        $this->assertSame(10.0, $payment->cost);
        $this->assertDatabaseHas('billing_events', ['payment_id' => $payment->id, 'kind' => 'receipt', 'amount' => 10]);
    }

    public function test_recalculation_does_not_touch_closed_period_with_unlocked_rows(): void
    {
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 10.0);
        $claim->update(['tariff' => 30.0]);
        $this->makePayment(30.0);
        Period::query()->whereKey($invoice->period_id)->update(['is_closed' => true]);

        app(RecalcClaimsPaidCommand::class)->execute($invoice->id);

        $this->assertSame(10.0, $claim->refresh()->cost);
        $this->assertSame(0.0, $this->paidOf($claim));
        $this->assertSame(30.0, $this->balance());
    }

    public function test_closed_period_protects_claims_even_without_individual_locks(): void
    {
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 25.0);
        $service = app(\Core\Domains\Billing\Claim\ClaimService::class);
        $stale = $service->getById($claim->id);
        $invoices = app(\Core\Domains\Billing\Invoice\InvoiceService::class);
        $invoices->getById($invoice->id);
        Period::query()->whereKey($invoice->period_id)->update(['is_closed' => true]);

        $this->assertWriteRejected(fn() => $service->save($stale->setCost(1.0)));
        $this->assertWriteRejected(fn() => $service->deleteById($claim->id));
        $this->assertWriteRejected(fn() => $service->save($stale->setId(null)));
        $this->assertSame(25.0, $claim->refresh()->cost);
        $this->assertSame(1, Claim::query()->where('invoice_id', $invoice->id)->count());
    }

    public function test_closed_period_rejects_review_and_bank_import_after_invoice_was_read(): void
    {
        $invoice = $this->makeInvoice();
        app(\Core\Domains\Billing\Invoice\InvoiceService::class)->getById($invoice->id);
        Period::query()->whereKey($invoice->period_id)->update(['is_closed' => true]);
        foreach ([null, 'bank'] as $source) {
            $row = new \Core\Domains\Billing\Events\ImportPaymentData(
                $invoice->id, 10.0, $this->account->id, 'Импорт', $source,
                $source ? '001' : null, $source ? '42' : null, '2026-01-03',
            );
            $input = new \Core\App\Billing\Payment\SaveImportPaymentsInput([$row]);
            $this->assertWriteRejected(fn() => app(\Core\App\Billing\Payment\SaveImportPaymentsCommand::class)->execute($input));
        }
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }

    public function test_deletion_checks_invoice_and_rechecks_paid_before_automatic_removal(): void
    {
        $invoice = $this->makeInvoice();
        $other = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $claim = $this->makeClaim($invoice, 25.0);
        $this->makePayment(25.0);
        app(AllocateCommand::class)->execute($claim->id, 25.0);
        $delete = app(DeleteClaimCommand::class);
        $this->assertWriteRejected(fn() => $delete->execute($claim->id, $other->id));
        $this->assertFalse($delete->execute($claim->id, $invoice->id, onlyUnpaid: true));
        $invoice->update(['is_locked' => true]);
        $this->assertWriteRejected(fn() => $delete->execute($claim->id, $invoice->id));
        $this->assertNull(Allocation::query()->sole()->reversed_at);
        $this->assertSame(25.0, $this->paidOf($claim));
        $this->assertSame(0.0, $this->balance());
    }

    public function test_invoice_delete_requires_open_empty_invoice(): void
    {
        $service = app(\Core\Domains\Billing\Invoice\InvoiceService::class);
        $invoice = $this->makeInvoice();
        $service->getById($invoice->id);
        $invoice->update(['is_locked' => true]);
        $this->assertWriteRejected(fn() => $service->deleteById($invoice->id));
        $invoice->update(['is_locked' => false]);
        $this->assertTrue($service->deleteById($invoice->id));
        $this->assertNull($service->getById($invoice->id));

        $other = $this->makeInvoice();
        $this->makeClaim($other, 10.0);
        $this->assertWriteRejected(fn() => $service->deleteById($other->id));
    }

    public function test_stale_invoice_cannot_be_moved_to_open_period(): void
    {
        $invoice = $this->makeInvoice();
        $other = $this->makeInvoice(Carbon::parse('2027-01-01'));
        $service = app(\Core\Domains\Billing\Invoice\InvoiceService::class);
        $stale = $service->getById($invoice->id);
        Period::query()->whereKey($invoice->period_id)->update(['is_closed' => true]);
        $this->assertWriteRejected(fn() => $service->save($stale->setPeriodId($other->period_id)));
        $this->assertWriteRejected(fn() => $service->deleteById($invoice->id));
        $this->assertNotSame($other->period_id, $invoice->refresh()->period_id);
    }

    private function assertWriteRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('Ожидался отказ в записи');
        }
        catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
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

    public function test_treasury_payment_retry_with_idempotency_key_and_stale_snapshots(): void
    {
        $user = $this->createAdminUser();
        $this->grantPermission($user, PermissionEnum::TREASURY_ACCESS);
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 50.0);
        app(RecalcClaimsPaidCommand::class)->execute($invoice->id, false);
        $this->actingAs($user);
        \lc::reset();
        $url = route(RouteNames::TREASURY_PAY);
        $payload = [
            'account_id' => $this->account->id,
            'amount' => 50,
            'allocations' => [['claim_id' => $claim->id, 'amount' => 50, 'expected_delta' => 5000]],
            'idempotencyKey' => 'treasury-1',
            'expectedBalance' => 0,
        ];
        $paymentId = $this->postJson($url, $payload)->assertOk()->json('paymentId');

        $this->postJson($url, $payload)->assertOk()->assertJsonPath('paymentId', $paymentId);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('billing_allocations', 1);
        $this->assertSame(50.0, $this->paidOf($claim));
        $this->assertSame(0.0, $this->balance());

        $this->postJson($url, array_replace($payload, ['idempotencyKey' => 'treasury-2', 'expectedBalance' => 100]))
            ->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);

        $this->postJson($url, array_replace($payload, ['idempotencyKey' => 'treasury-3']))
            ->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('billing_allocations', 1);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_correction_operations_reject_stale_previews(): void
    {
        if (User::query()->find(UserIdEnum::OWNER) === null) {
            User::factory()->create(['id' => UserIdEnum::OWNER]);
        }
        $admin = $this->createAdminUser();
        $this->grantPermission($admin, PermissionEnum::ADMIN_ACCESS);
        $this->grantPermission($admin, PermissionEnum::PAYMENTS_EDIT);
        $invoice = $this->makeInvoice();
        $source = $this->makeClaim($invoice, 40.0);
        $target = $this->makeClaim($invoice, 50.0);
        $payment = $this->makePayment(100.0);
        \App\Repositories\Billing\BillingLedger::receipt($payment);
        app(AllocateCommand::class)->execute($source->id, 40.0);
        $allocation = Allocation::query()->sole();
        $view = route(RouteNames::ADMIN_PAYMENT_MANAGE_VIEW, $payment->id);
        $correction = route(RouteNames::ADMIN_PAYMENT_MANAGE_CORRECTION, $payment->id);
        $this->actingAs($admin);
        \lc::reset();
        $move = [
            'kind' => 'reallocate', 'allocationId' => $allocation->id, 'targetId' => $target->id,
            'reason' => 'Исправление', 'expectedFree' => 6000, 'expectedTargetRemaining' => 5000,
            'expectedAmount' => 4000,
        ];
        $this->getJson($view)->assertOk()->assertJsonPath('billing.free', 6000);
        $this->postJson($correction, array_replace($move, ['expectedTargetRemaining' => 4999]))->assertUnprocessable();
        $this->postJson($correction, array_replace($move, ['expectedFree' => 5999]))->assertUnprocessable();
        $this->postJson($correction, array_replace($move, ['expectedAmount' => 3999]))->assertUnprocessable();
        $this->assertNull($allocation->refresh()->reversed_at);
        $this->postJson($correction, $move)->assertOk();

        $history = $this->getJson($view)->assertOk()->json('billing.events');
        $active = collect($history)->first(fn(array $event): bool => $event['canCorrect']
            && $event['kind'] === 'allocation' && $event['allocationId'] !== $allocation->id);
        $this->assertNotNull($active);
        $refund = [
            'kind' => 'refund', 'amount' => 1000, 'expectedFree' => 6000,
            'reference' => 'R-1', 'reason' => 'Возврат',
        ];
        $this->postJson($correction, $refund)->assertOk();
        $reverse = [
            'kind' => 'reversal', 'allocationId' => $active['allocationId'], 'reason' => 'Сторно',
            'expectedFree' => 6000, 'expectedAmount' => $active['amount'],
        ];
        $this->postJson($correction, $reverse)->assertUnprocessable();
        $this->postJson($correction, array_replace($reverse, ['expectedFree' => 5000, 'expectedAmount' => $active['amount'] + 1]))
            ->assertUnprocessable();
        $this->postJson($correction, array_replace($reverse, ['expectedFree' => 5000]))->assertOk();
        $this->artisan('billing:reconcile')->assertSuccessful();
    }

    public function test_pay_all_rejects_stale_preview(): void
    {
        if (User::query()->find(UserIdEnum::OWNER) === null) {
            User::factory()->create(['id' => UserIdEnum::OWNER]);
        }
        $admin = $this->createAdminUser();
        $this->grantPermission($admin, PermissionEnum::ADMIN_ACCESS);
        $this->grantPermission($admin, PermissionEnum::PAYMENTS_EDIT);
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 50.0);
        $payment = $this->makePayment(100.0);
        \App\Repositories\Billing\BillingLedger::receipt($payment);
        $this->actingAs($admin);
        \lc::reset();
        $preview = $this->getJson(route(RouteNames::ADMIN_PAYMENT_MANAGE_CAN_PAY_ALL, $invoice->id))
            ->assertOk()
            ->assertJsonPath('totalClaimsCents', 5000)
            ->assertJsonPath('balanceCents', 10000)
            ->assertJsonPath('willPayCents', 5000)
            ->json();
        app(AllocateCommand::class)->execute($claim->id, 10.0);
        $url = route(RouteNames::ADMIN_PAYMENT_MANAGE_PAY_ALL, $invoice->id);
        $this->postJson($url, [
            'expectedBalance' => $preview['balanceCents'],
            'expectedClaims' => $preview['totalClaimsCents'],
        ])->assertUnprocessable();
        $this->assertSame(10.0, $this->paidOf($claim));
        $this->assertSame(90.0, $this->balance());
        $this->postJson($url, ['expectedBalance' => 9000, 'expectedClaims' => 5000])->assertUnprocessable();
        $this->postJson($url, ['expectedBalance' => 9000, 'expectedClaims' => 4000])->assertOk();
        $this->assertSame(50.0, $this->paidOf($claim));
        $this->assertSame(50.0, $this->balance());
    }

    public function test_pay_claim_retry_with_idempotency_key_is_ignored(): void
    {
        if (User::query()->find(UserIdEnum::OWNER) === null) {
            User::factory()->create(['id' => UserIdEnum::OWNER]);
        }
        $admin = $this->createAdminUser();
        $this->grantPermission($admin, PermissionEnum::ADMIN_ACCESS);
        $this->grantPermission($admin, PermissionEnum::PAYMENTS_EDIT);
        $invoice = $this->makeInvoice();
        $claim = $this->makeClaim($invoice, 50.0);
        $payment = $this->makePayment(100.0);
        \App\Repositories\Billing\BillingLedger::receipt($payment);
        $this->actingAs($admin);
        \lc::reset();
        $url = route(RouteNames::ADMIN_PAYMENT_MANAGE_PAY_CLAIM);
        $payload = ['claim_id' => $claim->id, 'cost' => 20, 'idempotencyKey' => 'claim-1'];

        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, $payload)->assertOk();
        $this->assertSame(20.0, $this->paidOf($claim));
        $this->assertSame(1, Allocation::query()->count());
        $this->assertSame(80.0, $this->balance());

        $this->postJson($url, array_replace($payload, ['cost' => 10]))->assertUnprocessable();
        $this->assertSame(20.0, $this->paidOf($claim));
        $this->assertSame(1, Allocation::query()->count());
    }

    private function grantPermission(User $user, PermissionEnum $permission): void
    {
        RoleToPermissions::create([
            RoleToPermissions::ROLE       => $user->roles()->first()->id,
            RoleToPermissions::PERMISSION => $permission->value,
        ]);
        \lc::reset();
        \App\Repositories\Shared\Cache\CacheLocator::LocalCache()->dropAll();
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
