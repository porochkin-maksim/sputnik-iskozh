<?php declare(strict_types=1);

use App\Models\Billing\PaymentOdataDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable(PaymentOdataDocument::TABLE) && ! Schema::hasColumn(PaymentOdataDocument::TABLE, 'exported_by')) {
            Schema::table(PaymentOdataDocument::TABLE, static function (Blueprint $table): void {
                $table->foreignId('exported_by')->nullable()->after('exported_at')->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn(PaymentOdataDocument::TABLE, 'exported_by')) {
            Schema::table(PaymentOdataDocument::TABLE, static function (Blueprint $table): void {
                $table->dropConstrainedForeignId('exported_by');
            });
        }
    }
};