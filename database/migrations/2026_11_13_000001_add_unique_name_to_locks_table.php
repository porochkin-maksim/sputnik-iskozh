<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Одно имя блокировки — одна строка: захват становится атомарным на уровне БД.
 */
return new class extends Migration {
    private const string TABLE = 'locks';
    private const string INDEX = 'locks_name_unique';

    public function up(): void
    {
        if ( ! Schema::hasTable(self::TABLE) || $this->hasIndex()) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->unique('name', self::INDEX);
        });
    }

    public function down(): void
    {
        if ( ! Schema::hasTable(self::TABLE) || ! $this->hasIndex()) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });
    }

    private function hasIndex(): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', self::TABLE)
            ->where('INDEX_NAME', self::INDEX)
            ->exists()
        ;
    }
};
