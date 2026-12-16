<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DebtChains extends Command
{
    protected $signature = 'billing:debt-chains';
    protected $description = 'Расхождения переноса долга с учётом оплат всей цепочки, без исправления данных';

    public function handle(): int
    {
        $rows = DB::select('WITH RECURSIVE chain AS (
            SELECT id root_id,id,invoice_id,cost+cash_rounding cost,paid,CAST(cost+cash_rounding AS DECIMAL(32,2)) initial_cost,CAST(paid AS DECIMAL(32,2)) total_paid,
                   CAST(0 AS DECIMAL(32,2)) deviation,0 depth
            FROM claims WHERE original_claim_id IS NULL
            UNION ALL
            SELECT p.root_id,c.id,c.invoice_id,c.cost+c.cash_rounding,c.paid,p.initial_cost+c.cash_rounding,p.total_paid+c.paid,
                   c.cost-(p.cost-p.paid),p.depth+1
            FROM chain p JOIN claims c ON c.original_claim_id=p.id
        )
        SELECT t.root_id,t.id,i.account_id,t.depth,t.deviation,t.total_paid,t.cost-t.paid actual,
               t.initial_cost-t.total_paid expected,i.is_locked
        FROM chain t JOIN invoices i ON i.id=t.invoice_id
        WHERE t.depth>0 AND (t.deviation<>0 OR (i.is_locked=0 AND t.cost-t.paid<>t.initial_cost-t.total_paid))
        ORDER BY t.root_id,t.depth');
        $this->table(['Корень', 'Строка', 'Участок', 'Шаг', 'Разница шага', 'Оплачено', 'Остаток', 'По цепочке', 'Закрыт'],
            array_map(static fn($row) => (array) $row, $rows));
        $this->line('Строк с расхождениями — ' . count($rows));

        return self::SUCCESS;
    }
}
