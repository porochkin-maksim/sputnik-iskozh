<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('billing_allocations')->whereNull('reversed_at')
            ->whereRaw('(claim_id IS NULL OR payment_id IS NULL)')->exists()) {
            throw new RuntimeException('Действующие списания без ссылок');
        }
        DB::statement('ALTER TABLE billing_allocations
            DROP FOREIGN KEY billing_allocations_payment_id_foreign,
            DROP FOREIGN KEY billing_allocations_claim_id_foreign,
            ADD CONSTRAINT allocation_payment_fk FOREIGN KEY (payment_id) REFERENCES payments(id),
            ADD CONSTRAINT allocation_claim_fk FOREIGN KEY (claim_id) REFERENCES claims(id),
            ADD CONSTRAINT active_allocation_links CHECK (reversed_at IS NOT NULL OR (payment_id IS NOT NULL AND claim_id IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE billing_allocations
            DROP CHECK active_allocation_links,
            DROP FOREIGN KEY allocation_payment_fk,
            DROP FOREIGN KEY allocation_claim_fk,
            ADD CONSTRAINT billing_allocations_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
            ADD CONSTRAINT billing_allocations_claim_id_foreign FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE SET NULL');
    }
};
