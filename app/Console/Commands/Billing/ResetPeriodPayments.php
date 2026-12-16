<?php declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Period;
use Core\App\Billing\Payment\ResetPeriodPaymentsCommand;
use Core\Exceptions\ValidationException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class ResetPeriodPayments extends Command
{
    protected $signature = 'billing:period:reset-payments
                            {--period= : ID периода для сброса оплат}
                            {--force : Выполнить реальный сброс (без флага — только просмотр)}';

    protected $description = 'Сторнирует списания на начисления заданного периода: деньги возвращаются на балансы';

    public function handle(ResetPeriodPaymentsCommand $resetCommand): int
    {
        $periodId = (int) $this->option('period');

        if ( ! $periodId) {
            $this->error('Необходимо указать --period');

            return self::FAILURE;
        }

        $period = Period::query()->find($periodId);
        if ( ! $period) {
            $this->error("Период с ID {$periodId} не найден");

            return self::FAILURE;
        }

        $this->info("Период: {$period->name} (ID: {$period->id})");

        $allocations = $this->activeAllocations($periodId);

        $this->line('   Счетов:              ' . Invoice::query()->where(Invoice::PERIOD_ID, $periodId)->count());
        $this->line('   Списаний к сторно:   ' . $allocations->count());
        $this->line('   Сумма к возврату:    ' . (float) $allocations->sum(Allocation::AMOUNT));

        if ( ! $this->option('force')) {
            $this->warn('DRY-RUN: изменения не сохранены. Запустите с --force для применения.');

            return self::SUCCESS;
        }

        if ( ! $this->confirm('Сбросить оплаты и сторнировать списания?', false)) {
            $this->info('Отменено');

            return self::SUCCESS;
        }

        try {
            $result = $resetCommand->execute($periodId);
        }
        catch (ValidationException $e) {
            $this->error('Ошибка, ничего не изменено: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->line("Счетов обработано:     {$result['invoices']}");
        $this->line("Начислений обработано: {$result['claims']}");
        $this->line("Возвращено на балансы: {$result['returned']}");
        $this->info('Готово.');

        return self::SUCCESS;
    }

    /** Действующие списания на начисления периода. */
    private function activeAllocations(int $periodId): Builder
    {
        return Allocation::query()
            ->whereNull(Allocation::REVERSED_AT)
            ->whereHas(
                Allocation::CLAIM,
                static fn(Builder $claims) => $claims->whereHas(
                    Claim::RELATION_INVOICE,
                    static fn(Builder $invoices) => $invoices->where(Invoice::PERIOD_ID, $periodId),
                ),
            );
    }
}
