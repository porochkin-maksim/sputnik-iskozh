<?php declare(strict_types=1);

namespace Tests\Benchmarks;

use App\Models\Account\Account;
use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Service;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AllocateAllTest extends TestCase
{
    use DatabaseTruncation;

    protected array $exceptTables = ['billing_state'];

    public function beforeTruncatingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
    }

    public function test_parallel_allocation_on_long_histories(): void
    {
        foreach ([1, 10, 100] as $count) {
            foreach ([1, 2] as $workers) {
                $account = Account::factory()->create();
                $invoice = Invoice::factory()->create(['account_id' => $account->id]);
                $service = Service::factory()->create([
                    'period_id' => $invoice->period_id,
                    'type' => ServiceTypeEnum::MEMBERSHIP_FEE->value,
                ]);
                $claim = Claim::factory()->create([
                    'invoice_id' => $invoice->id, 'service_id' => $service->id,
                    'quantity' => 1, 'tariff' => 1000 + $count, 'cost' => 1000 + $count, 'paid' => 1000,
                ]);
                Payment::query()->insert(array_fill(0, 1000 + $count, [
                    'account_id' => $account->id, 'invoice_id' => null, 'verified' => true,
                    'cost' => 1, 'paid_at' => '2026-01-01',
                ]));
                $payments = Payment::query()->where('account_id', $account->id)->orderBy('id')->get();
                Allocation::query()->insert($payments->take(1000)->map(static fn(Payment $payment): array => [
                    'account_id' => $account->id, 'claim_id' => $claim->id, 'claim_name' => $claim->name,
                    'service_id' => $service->id, 'amount' => 1, 'payment_id' => $payment->id, 'created_at' => now(),
                ])->all());

                $this->runWorkers($account->id, $workers, $count);

                $this->assertSame($payments->modelKeys(), Allocation::query()->where('account_id', $account->id)
                    ->orderBy('id')->pluck('payment_id')->all());
                $events = DB::table('billing_events')->where('claim_id', $claim->id)->where('kind', 'allocation')
                    ->orderBy('allocation_id')->get();
                $this->assertSame($payments->slice(1000)->values()->modelKeys(), $events->pluck('payment_id')->all());
                $this->assertSame(Allocation::query()->whereIn('payment_id', $events->pluck('payment_id'))
                    ->orderBy('id')->pluck('id')->all(), $events->pluck('allocation_id')->all());
                $this->assertSame((float) $count, (float) $events->sum('amount'));
                $this->assertSame(1, $events->pluck('analytics')->unique()->count());
                $this->assertSame($invoice->id, json_decode($events->first()->analytics, true)['display']['invoice_id']);
                $this->assertSame((float) (1000 + $count), (float) $claim->refresh()->paid);
                $this->assertSame(0.0, app(BalanceService::class)->getBalance($account->id));
            }
        }
    }

    private function runWorkers(int $accountId, int $workers, int $count): void
    {
        $processes = [];
        $gate = tmpfile();
        $this->assertTrue(flock($gate, LOCK_EX));
        $path = stream_get_meta_data($gate)['uri'];
        try {
            for ($i = 0; $i < $workers; ++$i) {
                $processes[] = $process = new Process([PHP_BINARY, __DIR__.'/allocate.php', (string) $accountId, $path], base_path(), [
                    'APP_ENV' => 'testing', 'DB_DATABASE' => 'testing', 'CACHE_DRIVER' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'null',
                ]);
                $process->start();
            }
            foreach ($processes as $process) {
                while (!str_contains($process->getErrorOutput(), 'READY')) {
                    $process->checkTimeout();
                    if (!$process->isRunning()) {
                        $this->fail($process->getErrorOutput());
                    }
                    usleep(10000);
                }
            }
            flock($gate, LOCK_UN);
            $starts = $ends = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                [$start, $end, $queries] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                $starts[] = $start;
                $ends[] = $end;
                fprintf(STDERR, "%d allocations, %d workers: %d SQL, %.2f ms\n", $count, $workers, $queries, ($end - $start) / 1e6);
            }
            $this->assertLessThan(min($ends), max($starts));
        } finally {
            fclose($gate);
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }
}
