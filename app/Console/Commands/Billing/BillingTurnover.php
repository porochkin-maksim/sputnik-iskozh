<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Repositories\Billing\BillingLedger;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BillingTurnover extends Command
{
    protected $signature = 'billing:turnover {month : ГГГГ-ММ}';
    protected $description = 'Предварительная сверка распределений по аналитике без отправки в 1С';

    public function handle(): int
    {
        BillingLedger::assertReady();
        $month = $this->argument('month');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            $this->error('Укажите месяц в формате ГГГГ-ММ');

            return self::FAILURE;
        }
        $start = CarbonImmutable::parse($month . '-01');
        $rows = DB::select('SELECT account_id, service_id, CAST(analytics AS CHAR) dimensions,
                SUM(amount) amount, COUNT(*) entries
            FROM billing_events WHERE kind IN ("allocation","reversal")
            AND accounting_date >= ? AND accounting_date < ?
            GROUP BY account_id, service_id, dimensions ORDER BY account_id, service_id, dimensions',
            [$start->toDateString(), $start->addMonth()->toDateString()]);
        $this->table(['Участок', 'Услуга', 'Аналитика', 'Оборот', 'Событий'], array_map(static fn($row) => (array) $row, $rows));

        return self::SUCCESS;
    }
}
