<?php declare(strict_types=1);

use App\Models\Billing\Payment;
use App\Models\Billing\Transaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_odata_documents')) {
            return;
        }

        Schema::create('payment_odata_documents', static function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained((new Payment)->getTable())->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained((new Transaction)->getTable())->cascadeOnDelete();
            $table->string('direction', 16);
            $table->string('basis', 32);
            $table->string('odata_ref_key', 36)->nullable()->unique();
            $table->string('odata_number', 32)->nullable();
            $table->unsignedTinyInteger('odata_status')->default(0);
            $table->text('odata_error')->nullable();
            $table->decimal('cost', 20)->default(0);
            $table->timestamp('exported_at')->nullable();
            $table->foreignId('exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_odata_documents');
    }
};
