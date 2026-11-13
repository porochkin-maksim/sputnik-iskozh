<?php declare(strict_types=1);

use App\Models\Billing\Service;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services') && ! Schema::hasColumn('services', 'odata_article_key')) {
            Schema::table('services', static function (Blueprint $table) {
                $table->string(Service::ODATA_ARTICLE_KEY, 36)->nullable()->after(Service::ODATA_CONTRACT_KEY);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'odata_article_key')) {
            Schema::table('services', static function (Blueprint $table) {
                $table->dropColumn(Service::ODATA_ARTICLE_KEY);
            });
        }
    }
};
