<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Payment;
use App\Repositories\Billing\BillingLedger;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Этап 2 плана docs/billing-allocation-plan.md: перенос списаний из payment_transactions в billing_allocations.
 *
 * Перенос идёт одной транзакцией БД: либо перенесено всё и сверка сошлась, либо не изменилось ничего.
 * Признак «строка перенесена» один — billing_allocations.source_transaction_id, поэтому повторный запуск
 * и запуск после падения приводят к тому же состоянию.
 *
 * Запускать только вместе с отключением старой записи в payment_transactions (этап 3, один релиз).
 */
class MigrateAllocations extends Command
{
    private const float TOLERANCE    = 0.005;
    private const int   REPORT_LIMIT = 10;

    /** Транзакции-списания, которых ещё нет в billing_allocations. Нулевые суммы — не деньги, не переносятся. */
    private const string PENDING = <<<'SQL'
          FROM payment_transactions tx
          JOIN payments p ON p.id = tx.payment_id
          JOIN claims c   ON c.id = tx.claim_id
          JOIN invoices i ON i.id = c.invoice_id
         WHERE tx.cost <> 0
           AND NOT EXISTS (SELECT 1 FROM billing_allocations a WHERE a.source_transaction_id = tx.id)
        SQL;

    protected $signature = 'billing:migrate-allocations
                            {--dry-run : Выполнить перенос и сверку, но ничего не сохранять}
                            {--force : Выполнить перенос без подтверждения}';

    protected $description = 'Переносит строки списаний из payment_transactions (claim_id IS NOT NULL) в billing_allocations';

    public function handle(): int
    {
        $dryRun  = (bool) $this->option('dry-run');
        $pending = (int) DB::selectOne('SELECT COUNT(*) AS n ' . self::PENDING)->n;

        $this->line("К переносу: {$pending}");

        if ($this->reportProblems('Перенос невозможен', $this->findBlockers())) {
            return self::FAILURE;
        }

        if ($pending > 0 && ! $dryRun && ! $this->option('force')
            && ! $this->confirm("Перенести {$pending} списаний в billing_allocations?", false)) {
            $this->info('Отменено');

            return self::SUCCESS;
        }

        DB::beginTransaction();

        try {
            $activated = DB::table('billing_state')->where('id', 1)->lockForUpdate()->value('activated_at');
            if ($activated && DB::table('billing_events')->exists()) {
                if ($pending) {
                    $this->error('После переключения появились новые старые транзакции');
                    DB::rollBack();

                    return self::FAILURE;
                }
                DB::rollBack();

                return $this->call('billing:reconcile');
            }

            $transferred = $this->transfer();
            if (!$activated || $transferred > 0 || DB::table('payments')->where('verified', true)->exists()) {
                foreach (Payment::query()->where('verified', true)->lazyById() as $payment) {
                    BillingLedger::receipt($payment, true);
                }
                foreach (Allocation::query()->whereNull('reversed_at')->lazyById() as $allocation) {
                    BillingLedger::allocation($allocation, true);
                }
                if ($this->call('billing:reconcile', ['--migration' => true]) !== self::SUCCESS) {
                    DB::rollBack();

                    return self::FAILURE;
                }
                DB::table('billing_state')->where('id', 1)->update(['activated_at' => now()]);
            }
            $failed = $this->reportProblems('Сверка не сошлась, перенос отменён', $this->reconcile());
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }

        if ($failed || $dryRun) {
            DB::rollBack();
        }
        else {
            DB::commit();
        }

        if ($failed) {
            return self::FAILURE;
        }

        $this->info($dryRun
            ? "DRY-RUN: было бы перенесено {$transferred}, сверка сошлась, изменения не сохранены."
            : "Перенесено: {$transferred}, сверка сошлась.");

        return self::SUCCESS;
    }

    /**
     * Причины, по которым строку нельзя превратить в списание: нарушены инварианты домена Allocation.
     *
     * @return array<string, int[]> причина => id транзакций
     */
    private function findBlockers(): array
    {
        $rows = DB::select(
            'SELECT tx.id,
                    CASE
                        WHEN tx.cost < 0                  THEN "отрицательная сумма списания"
                        WHEN p.account_id IS NULL         THEN "у поступления не указан лицевой счёт"
                        WHEN p.verified = 0               THEN "списание из неподтверждённого поступления"
                        WHEN p.account_id <> i.account_id THEN "поступление и начисление на разных лицевых счетах"
                    END AS reason
             ' . self::PENDING . '
             HAVING reason IS NOT NULL
             ORDER BY tx.id',
        );

        // после переноса старая запись изменила или пересоздала транзакцию: списание осталось, а источника нет
        $stale = DB::select(
            'SELECT a.source_transaction_id AS id,
                    "перенесённое списание не соответствует транзакции — старая запись работала после переноса" AS reason
               FROM billing_allocations a
              WHERE a.source_transaction_id IS NOT NULL
                AND a.reversed_at IS NULL
                AND NOT EXISTS (
                        SELECT 1 FROM payment_transactions tx
                         WHERE tx.id = a.source_transaction_id
                           AND tx.payment_id = a.payment_id
                           AND tx.claim_id = a.claim_id
                           AND tx.cost = a.amount
                    )
              ORDER BY a.source_transaction_id',
        );

        return self::groupByReason([...$rows, ...$stale]);
    }

    private function transfer(): int
    {
        return DB::affectingStatement(
            'INSERT INTO billing_allocations
                    (account_id, payment_id, claim_id, claim_name, service_id, amount, source_transaction_id, created_at)
             SELECT p.account_id, tx.payment_id, tx.claim_id, c.name,
                    COALESCE(c.original_service_id, c.service_id), tx.cost, tx.id, tx.created_at
             ' . self::PENDING,
        );
    }

    /**
     * Сверка из плана: баланс каждого лицевого счёта и оплата каждого начисления не изменились.
     *
     * @return array<string, int[]> причина => id лицевых счетов / начислений
     */
    private function reconcile(): array
    {
        $accounts = DB::select(
            'SELECT pay.account_id AS id, "баланс лицевого счёта изменился" AS reason
               FROM (SELECT account_id, SUM(cost) AS total
                       FROM payments
                      WHERE verified = 1 AND account_id IS NOT NULL
                      GROUP BY account_id) pay
               LEFT JOIN (SELECT p.account_id, SUM(tx.cost) AS free
                            FROM payment_transactions tx
                            JOIN payments p ON p.id = tx.payment_id
                           WHERE tx.claim_id IS NULL AND p.verified = 1
                           GROUP BY p.account_id) old ON old.account_id = pay.account_id
               LEFT JOIN (SELECT account_id, SUM(amount) AS allocated
                            FROM billing_allocations
                           WHERE reversed_at IS NULL
                           GROUP BY account_id) alloc ON alloc.account_id = pay.account_id
              WHERE ABS(pay.total - COALESCE(alloc.allocated, 0) - COALESCE(old.free, 0)) > ?
              ORDER BY pay.account_id',
            [self::TOLERANCE],
        );

        $claims = DB::select(
            'SELECT c.id, "оплата начисления (claims.paid) не равна сумме списаний" AS reason
               FROM claims c
               JOIN invoices i ON i.id = c.invoice_id
               LEFT JOIN (SELECT claim_id, SUM(amount) AS allocated
                            FROM billing_allocations
                           WHERE reversed_at IS NULL
                           GROUP BY claim_id) alloc ON alloc.claim_id = c.id
              WHERE i.type <> ?
                AND ABS(c.paid - COALESCE(alloc.allocated, 0)) > ?
              ORDER BY c.id',
            [InvoiceTypeEnum::OUTCOME->value, self::TOLERANCE],
        );

        return self::groupByReason([...$accounts, ...$claims]);
    }

    /**
     * @param array<string, int[]> $problems
     */
    private function reportProblems(string $title, array $problems): bool
    {
        if ($problems === []) {
            return false;
        }

        $this->error($title . ':');

        foreach ($problems as $reason => $ids) {
            $shown = implode(', ', array_slice($ids, 0, self::REPORT_LIMIT));
            $more  = count($ids) > self::REPORT_LIMIT ? ', …' : '';

            $this->line(sprintf('   %s — %d (id: %s%s)', $reason, count($ids), $shown, $more));
        }

        return true;
    }

    /**
     * @param object[] $rows строки с полями id и reason
     *
     * @return array<string, int[]>
     */
    private static function groupByReason(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $result[$row->reason][] = (int) $row->id;
        }

        return $result;
    }
}
