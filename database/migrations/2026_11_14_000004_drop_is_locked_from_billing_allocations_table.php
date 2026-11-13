<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Блокировка списания — копия факта «период начисления закрыт». Храним его в одном месте (claims.is_locked),
 * сторно проверяет начисление.
 */
return new class extends Migration {
    private const string TABLE = 'billing_allocations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'is_locked')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropColumn('is_locked');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'is_locked')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->boolean('is_locked')->default(false);
            });
        }
    }
};
