<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Repositories\Billing\BillingLedger;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PreviewBillingMonth extends Command
{
    protected $signature = 'billing:preview-month {month : ГГГГ-ММ} {--strict : Ошибка при наличии замечаний}';
    protected $description = 'Контрольный отчёт для сверки с 1С в JSON, суммы в копейках, без отправки';

    public function handle(): int
    {
        $month = $this->argument('month');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            $this->error('Укажите месяц в формате ГГГГ-ММ');

            return self::FAILURE;
        }
        $report = DB::transaction(fn() => $this->report($month));
        $report['sha256'] = hash('sha256', json_encode($report, JSON_THROW_ON_ERROR));
        $this->line(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $this->option('strict') && $report['issues'] ? self::FAILURE : self::SUCCESS;
    }

    private function report(string $month): array
    {
        BillingLedger::assertReady();
        $start = CarbonImmutable::parse($month . '-01');
        $end = $start->addMonth()->toDateString();
        $activation = DB::table('billing_state')->where('id', 1)->value('activated_at');
        $report = [
            'month' => $month,
            'unit' => 'kopeck',
            'activated_at' => $activation,
            'accounts' => [],
            'receipts_and_debits' => [],
            'distributions' => [],
            'roundings' => [],
            'issues' => [],
        ];
        if (substr($activation, 0, 7) > $month) {
            $report['issues'][] = 'Месяц предшествует переходу на журнал';
        }
        $groups = [];
        $events = DB::table('billing_events')
            ->where('kind', '<>', 'bank_match')
            ->where(static fn($q) => $q->where('accounting_date', '<', $end)
                ->orWhereNull('accounting_date')->orWhereIn('kind', ['opening_receipt', 'opening_allocation']))
            ->selectRaw('*, CAST(amount * 100 AS SIGNED) AS cents')
            ->orderBy('id')->cursor();

        foreach ($events as $event) {
            $opening = in_array($event->kind, ['opening_receipt', 'opening_allocation'], true);
            if ($opening && substr($activation, 0, 7) > $month) {
                continue;
            }
            if (!$opening && !$event->accounting_date) {
                $report['issues'][] = $event->event_key . ' — неизвестна дата';
                continue;
            }
            if (in_array($event->kind, ['cash_rounding', 'rounding_reversal'], true)) {
                if ($event->accounting_date >= $start->toDateString()) {
                    $report['roundings'][] = [
                        'key' => $event->event_key, 'original_event_id' => $event->original_event_id,
                        'account_id' => $event->account_id, 'payment_id' => $event->payment_id,
                        'claim_id' => $event->claim_id, 'service_id' => $event->service_id,
                        'date' => $event->accounting_date, 'amount' => $event->cents,
                        'analytics' => json_decode($event->analytics, true, flags: JSON_THROW_ON_ERROR),
                    ];
                }
                continue;
            }
            $account = $event->account_id;
            $report['accounts'][$account] ??= [
                'opening' => 0, 'receipt' => 0, 'refund' => 0, 'cancellation' => 0,
                'allocation' => 0, 'reversal' => 0, 'closing' => 0,
            ];
            $distribution = in_array($event->kind, ['opening_allocation', 'allocation', 'reversal'], true);
            $delta = $distribution ? -$event->cents : $event->cents;
            $report['accounts'][$account]['closing'] += $delta;
            if ($opening || $event->accounting_date < $start->toDateString()) {
                $report['accounts'][$account]['opening'] += $delta;
                continue;
            }

            $report['accounts'][$account][$event->kind] += $event->cents;
            $analytics = json_decode($event->analytics, true, flags: JSON_THROW_ON_ERROR);
            $keys = $analytics['receipt'] ?? $analytics;
            foreach (['organization_key', 'account_key'] as $field) {
                if (empty($keys[$field])) {
                    $report['issues'][] = $event->event_key . ' — отсутствует ' . $field;
                }
            }
            if (!$distribution) {
                $report['receipts_and_debits'][] = [
                    'key' => $event->event_key,
                    'payment_id' => $event->payment_id,
                    'account_id' => $account,
                    'date' => $event->accounting_date,
                    'amount' => $event->cents,
                    'analytics' => $analytics,
                ];
                continue;
            }

            if (empty($keys['odata_basis_key']) && empty($keys['odata_contract_key'])) {
                $report['issues'][] = $event->event_key . ' — проверить основание или договор услуги';
            }
            unset($analytics['display']);
            $key = hash('sha256', json_encode([$account, $event->service_id, $analytics], JSON_THROW_ON_ERROR));
            $groups[$key] ??= [
                'account_id' => $account,
                'service_id' => $event->service_id,
                'analytics' => $analytics,
                'amount' => 0,
                'events' => [],
            ];
            $groups[$key]['amount'] += $event->cents;
            $groups[$key]['events'][] = ['key' => $event->event_key, 'date' => $event->accounting_date, 'amount' => $event->cents];
        }
        ksort($groups);
        ksort($report['accounts']);
        $report['distributions'] = array_values($groups);
        foreach ($report['accounts'] as $id => $balance) {
            if ($balance['closing'] < 0) {
                $report['issues'][] = 'Отрицательный остаток участка ' . $id;
            }
        }

        return $report;
    }
}
