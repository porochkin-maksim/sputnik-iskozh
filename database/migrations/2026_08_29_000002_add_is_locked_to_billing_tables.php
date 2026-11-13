<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const array TABLES = [
        'invoices'             => 'comment',
        'payments'             => 'comment',
        'claims'               => 'quantity',
        'payment_transactions' => 'type',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $afterColumn) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'is_locked')) {
                Schema::table($table, static function (Blueprint $table) use ($afterColumn): void {
                    $table->boolean('is_locked')->after($afterColumn)->default(false);
                });
            }
        }

        $this->lockClosedPeriods();
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_locked')) {
                Schema::table($table, static function (Blueprint $table): void {
                    $table->dropColumn('is_locked');
                });
            }
        }
    }

    private function lockClosedPeriods(): void
    {
        if ( ! Schema::hasTable('periods') || ! Schema::hasColumn('periods', 'is_closed')) {
            return;
        }

        $invoiceIds = DB::table('invoices')
            ->join('periods', 'periods.id', '=', 'invoices.period_id')
            ->where('periods.is_closed', true)
            ->pluck('invoices.id');

        if (Schema::hasColumn('invoices', 'is_locked') && $invoiceIds->isNotEmpty()) {
            DB::table('invoices')->whereIn('id', $invoiceIds)->update(['is_locked' => true]);
        }

        $paymentIds = DB::table('payments')
            ->whereIn('invoice_id', $invoiceIds)
            ->pluck('id');

        if (Schema::hasColumn('payments', 'is_locked') && $paymentIds->isNotEmpty()) {
            DB::table('payments')->whereIn('id', $paymentIds)->update(['is_locked' => true]);
        }

        $claimIds = DB::table('claims')
            ->whereIn('invoice_id', $invoiceIds)
            ->pluck('id');

        if (Schema::hasColumn('claims', 'is_locked') && $claimIds->isNotEmpty()) {
            DB::table('claims')->whereIn('id', $claimIds)->update(['is_locked' => true]);
        }

        if (Schema::hasColumn('payment_transactions', 'is_locked')) {
            DB::table('payment_transactions')
                ->whereIn('claim_id', $claimIds)
                ->update(['is_locked' => true]);
        }
    }
};
