<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Каждый документ 1С принадлежит платежу: проставляем payment_id документам, созданным по транзакции.
 * 2. Удаление транзакции не должно стирать запись о документе в 1С — иначе документ в 1С теряется.
 *    Запись остаётся с transaction_id = null и удаляется из 1С при следующей синхронизации платежа.
 */
return new class extends Migration {
    private const string TABLE = 'payment_odata_documents';

    public function up(): void
    {
        if ( ! Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)
            ->whereNull('payment_id')
            ->whereNotNull('transaction_id')
            ->update([
                'payment_id' => DB::raw('(SELECT payment_id FROM payment_transactions WHERE payment_transactions.id = ' . self::TABLE . '.transaction_id)'),
            ]);

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropForeign(['transaction_id']);
            $table->foreign('transaction_id')->references('id')->on('payment_transactions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if ( ! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropForeign(['transaction_id']);
            $table->foreign('transaction_id')->references('id')->on('payment_transactions')->cascadeOnDelete();
        });
    }
};
