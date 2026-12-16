<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('billing_allocations')->whereRaw('amount <= 0 OR (reversed_at IS NULL AND (claim_id IS NULL OR payment_id IS NULL))')->exists()) {
            throw new RuntimeException('Нарушена целостность списаний');
        }

        Schema::table('payments', static function (Blueprint $table): void {
            $table->string('source_key', 96)->nullable()->unique();
        });
        Schema::create('billing_state', static function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('activated_at')->nullable();
        });
        DB::table('billing_state')->insert([
            'id' => 1,
            'activated_at' => DB::table('payments')->exists() || DB::table('payment_transactions')->exists() ? null : now(),
        ]);
        Schema::create('billing_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 96)->unique();
            $table->string('kind', 32);
            $table->unsignedBigInteger('account_id')->index();
            $table->unsignedBigInteger('payment_id')->index();
            $table->unsignedBigInteger('allocation_id')->nullable()->index();
            $table->unsignedBigInteger('claim_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->unsignedBigInteger('original_event_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason')->nullable();
            $table->uuid('group_id')->nullable();
            $table->decimal('amount', 20, 2);
            $table->json('analytics');
            $table->date('accounting_date')->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
        });
        DB::statement('ALTER TABLE billing_allocations ADD CONSTRAINT positive_allocation CHECK (amount > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE billing_allocations DROP CHECK positive_allocation');
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('billing_state');
        Schema::table('payments', static fn(Blueprint $table) => $table->dropColumn('source_key'));
    }
};
