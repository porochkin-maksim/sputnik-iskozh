<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('billing_export_batches')) {
            return;
        }

        Schema::create('billing_export_batches', static function (Blueprint $table): void {
            $table->id();
            $table->string('organization_key', 36);
            $table->char('month', 7);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedTinyInteger('status')->default(0);
            $table->char('checksum', 64);
            $table->string('external_id', 36)->nullable()->unique();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('exported_at')->nullable();
            $table->foreignId('exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_key', 'month', 'version']);
            $table->index(['month', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_export_batches');
    }
};
