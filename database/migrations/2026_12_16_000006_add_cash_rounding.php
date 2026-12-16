<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('claims', static function (Blueprint $table): void {
            $table->decimal('cash_rounding', 4, 2)->default(0);
        });
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->unsignedBigInteger('rounding_payment_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('billing_events')->where('kind', 'cash_rounding')->exists()) {
            throw new RuntimeException('В журнале есть кассовые округления');
        }
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropColumn('rounding_payment_id');
        });
        Schema::table('claims', static function (Blueprint $table): void {
            $table->dropColumn('cash_rounding');
        });
    }
};
