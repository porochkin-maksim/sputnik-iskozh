<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileBilling extends Command
{
    protected $signature = 'billing:reconcile {--migration : Сравнить с остатками до переключения}';
    protected $description = 'Сверка поступлений, списаний, журнала и начислений без изменения данных';

    public function handle(): int
    {
        return DB::transaction(function (): int {
            $checks = [
                'Связи списаний' => 'SELECT a.id FROM billing_allocations a
                    LEFT JOIN payments p ON p.id=a.payment_id LEFT JOIN claims c ON c.id=a.claim_id
                    LEFT JOIN invoices i ON i.id=c.invoice_id
                    WHERE a.reversed_at IS NULL AND (p.id IS NULL OR c.id IS NULL OR i.id IS NULL
                    OR p.verified<>1 OR a.amount<=0
                    OR (i.type=3 AND (i.is_locked<>1 OR NOT EXISTS (
                        SELECT 1 FROM payment_transactions t WHERE t.id=a.source_transaction_id
                        AND t.payment_id=a.payment_id AND t.claim_id=a.claim_id AND t.cost=a.amount))) OR NOT (p.account_id <=> a.account_id)
                    OR NOT (i.account_id <=> a.account_id) OR NOT (a.service_id <=> COALESCE(c.original_service_id,c.service_id)))',
                'Поступления' => 'SELECT p.id FROM payments p LEFT JOIN billing_events e ON e.event_key=CONCAT("receipt:",p.id)
                    WHERE p.verified=1 AND (p.account_id IS NULL OR e.id IS NULL OR e.amount<>p.cost OR e.account_id<>p.account_id
                    OR p.cost + (SELECT COALESCE(SUM(amount),0) FROM billing_events WHERE payment_id=p.id AND kind IN ("refund","cancellation")) < (SELECT COALESCE(SUM(amount),0) FROM billing_allocations WHERE payment_id=p.id AND reversed_at IS NULL))',
                'Журнал списаний' => 'SELECT a.id FROM billing_allocations a
                    LEFT JOIN billing_events e ON e.event_key=CONCAT("allocation:",a.id)
                    LEFT JOIN billing_events r ON r.event_key=CONCAT("reversal:",a.id)
                    WHERE e.id IS NULL OR (e.kind="allocation" AND e.accounting_date IS NULL)
                    OR e.amount<>a.amount OR e.account_id<>a.account_id
                    OR (a.reversed_at IS NULL)<>(r.id IS NULL) OR r.amount<>-e.amount OR r.original_event_id<>e.id',
                'Начисления' => 'SELECT c.id FROM claims c JOIN invoices i ON i.id=c.invoice_id
                    LEFT JOIN (SELECT claim_id,SUM(amount) paid FROM billing_allocations WHERE reversed_at IS NULL GROUP BY claim_id) a
                    ON a.claim_id=c.id WHERE c.is_locked<>i.is_locked OR (i.type=3 AND c.cost<>c.paid)
                    OR (i.type<>3 AND (c.paid<>COALESCE(a.paid,0) OR c.paid>c.cost+c.cash_rounding OR c.paid<0))',
                'Округления' => 'SELECT c.id FROM claims c
                    LEFT JOIN (SELECT claim_id,SUM(amount) amount FROM billing_events
                        WHERE kind IN ("cash_rounding","rounding_reversal") GROUP BY claim_id) e ON e.claim_id=c.id
                    WHERE c.cash_rounding<>COALESCE(e.amount,0)
                    UNION ALL SELECT i.id FROM invoices i JOIN claims c ON c.invoice_id=i.id
                    GROUP BY i.id,i.rounding_payment_id,i.rounding,i.cost HAVING SUM(c.cash_rounding)<>IF(i.rounding_payment_id IS NULL,0,i.rounding)
                        OR (i.rounding_payment_id IS NOT NULL AND SUM(c.cost+c.cash_rounding)<>i.cost)',
                'Счета' => 'SELECT i.id FROM invoices i JOIN periods p ON p.id=i.period_id
                    LEFT JOIN (SELECT invoice_id,SUM(paid) paid FROM claims GROUP BY invoice_id) c ON i.id=c.invoice_id
                    WHERE i.is_locked<>p.is_closed OR i.paid<>COALESCE(c.paid,0) OR (i.type=3 AND i.paid<>i.cost)',
                'Остатки участков' => 'SELECT account_id id FROM (
                    SELECT account_id,cost amount FROM payments WHERE verified=1
                    UNION ALL SELECT account_id,amount FROM billing_events WHERE kind IN ("refund","cancellation")
                    UNION ALL SELECT account_id,-amount FROM billing_allocations WHERE reversed_at IS NULL
                    UNION ALL SELECT account_id,IF(kind IN ("receipt","opening_receipt","refund","cancellation"),-amount,amount) FROM billing_events WHERE kind NOT IN ("cash_rounding","rounding_reversal")
                    ) t GROUP BY account_id HAVING SUM(amount)<>0',
            ];
            if ($this->option('migration')) {
                $checks['Остатки платежей до переноса'] = 'SELECT p.id FROM payments p WHERE p.verified=1 AND p.cost <>
                    (SELECT COALESCE(SUM(amount),0) FROM billing_allocations WHERE payment_id=p.id AND reversed_at IS NULL)
                    + (SELECT COALESCE(SUM(cost),0) FROM payment_transactions WHERE payment_id=p.id AND claim_id IS NULL)';
            } elseif (!DB::table('billing_state')->where('id', 1)->value('activated_at')) {
                $this->error('Переключение ещё не выполнено');

                return self::FAILURE;
            }

            $failed = false;
            foreach ($checks as $label => $sql) {
                $rows = DB::select($sql);
                if ($rows) {
                    $failed = true;
                    $this->error($label . ' — ' . count($rows) . ', ID ' . implode(', ', array_slice(array_column($rows, 'id'), 0, 10)));
                }
            }
            $total = DB::selectOne('SELECT COUNT(*) n, COALESCE(SUM(amount),0) used_amount,
                (SELECT SUM(cost) FROM payments WHERE verified=1)+(SELECT COALESCE(SUM(amount),0) FROM billing_events WHERE kind IN ("refund","cancellation"))-COALESCE(SUM(amount),0) free_amount
                FROM billing_allocations WHERE reversed_at IS NULL');
            $this->line("Списаний {$total->n}, сумма {$total->used_amount}, свободно {$total->free_amount}");

            return $failed ? self::FAILURE : self::SUCCESS;
        });
    }
}
