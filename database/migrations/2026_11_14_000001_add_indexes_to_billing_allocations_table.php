<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Суммы действующих списаний (reversed_at IS NULL) считаются по лицевому счёту, поступлению и начислению.
 */
return new class extends Migration {
    private const string TABLE = 'billing_allocations';

    private const array INDEXES = [
        'billing_allocations_account_active_idx' => ['account_id', 'reversed_at'],
        'billing_allocations_payment_active_idx' => ['payment_id', 'reversed_at'],
        'billing_allocations_claim_active_idx'   => ['claim_id', 'reversed_at'],
    ];

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            foreach (self::INDEXES as $name => $columns) {
                $table->index($columns, $name);
            }
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            foreach (array_keys(self::INDEXES) as $name) {
                $table->dropIndex($name);
            }
        });
    }
};
