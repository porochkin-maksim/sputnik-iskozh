<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Списание хранит настоящую услугу начисления вместо грубого типа (членские/электричество/целевые):
 * основание 1С у целевых взносов своё на каждую услугу, а у долга услуга начисления — DEBT без ключей 1С.
 * Таблица на этом этапе пустая (запись ещё не переключена), поэтому колонка добавляется обязательной.
 */
return new class extends Migration {
    private const string TABLE = 'billing_allocations';

    public function up(): void
    {
        if ( ! Schema::hasTable(self::TABLE)) {
            return;
        }

        if ( ! Schema::hasColumn(self::TABLE, 'service_id')) {
            if (DB::table(self::TABLE)->exists()) {
                throw new RuntimeException('billing_allocations не пуста: service_id нельзя добавить без переноса данных');
            }

            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->foreignId('service_id')->after('claim_name')->constrained('services');
            });
        }

        if (Schema::hasColumn(self::TABLE, 'type')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropColumn('type');
            });
        }
    }

    public function down(): void
    {
        if ( ! Schema::hasTable(self::TABLE)) {
            return;
        }

        if ( ! Schema::hasColumn(self::TABLE, 'type')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->unsignedTinyInteger('type')->nullable()->after('amount');
            });
        }

        if (Schema::hasColumn(self::TABLE, 'service_id')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropConstrainedForeignId('service_id');
            });
        }
    }
};
