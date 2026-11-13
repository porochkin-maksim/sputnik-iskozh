<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Долг от долга»: при переносе долга в следующий период в original_service_id записывалась услуга DEBT
 * предыдущего периода, и настоящая услуга (членские, целевые…) терялась.
 * Восстанавливаем её по цепочке original_claim_id. Повторный запуск ничего не меняет.
 */
return new class extends Migration {
    private const int DEBT_SERVICE_TYPE = 5;
    private const int MAX_CHAIN_DEPTH   = 20;

    public function up(): void
    {
        if ( ! Schema::hasColumn('claims', 'original_service_id') || ! Schema::hasColumn('claims', 'original_claim_id')) {
            return;
        }

        // каждый проход поднимает настоящую услугу на один шаг вниз по цепочке долгов
        for ($i = 0; $i < self::MAX_CHAIN_DEPTH; $i++) {
            $updated = DB::update(
                'UPDATE claims c
                   JOIN services os  ON os.id = c.original_service_id AND os.type = ?
                   JOIN claims p     ON p.id = c.original_claim_id
                   JOIN services pos ON pos.id = p.original_service_id AND pos.type <> ?
                    SET c.original_service_id = p.original_service_id',
                [self::DEBT_SERVICE_TYPE, self::DEBT_SERVICE_TYPE],
            );

            if ($updated === 0) {
                break;
            }
        }
    }

    public function down(): void
    {
        // починка данных не откатывается: прежнее значение было ошибочным
    }
};
