<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('billing_export_batch_items')) {
            return;
        }

        Schema::create('billing_export_batch_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('billing_export_batches')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('billing_events')->nullOnDelete();
            $table->string('event_key', 96);
            $table->string('kind', 32);
            $table->decimal('amount', 20, 2);
            $table->date('accounting_date')->nullable();
            $table->json('analytics');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['batch_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_export_batch_items');
    }
};
