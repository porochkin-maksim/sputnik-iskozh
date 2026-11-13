<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_transactions') && ! Schema::hasColumn('payment_transactions', 'type')) {
            Schema::table('payment_transactions', static function (Blueprint $table): void {
                $table->unsignedTinyInteger('type')->nullable()->after('cost');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_transactions', 'type')) {
            Schema::table('payment_transactions', static function (Blueprint $table): void {
                $table->dropColumn('type');
            });
        }
    }
};
