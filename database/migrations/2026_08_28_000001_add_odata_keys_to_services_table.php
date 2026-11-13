<?php declare(strict_types=1);

use App\Models\Billing\Service;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services') && ! Schema::hasColumn('services', 'odata_operation')) {
            Schema::table('services', static function (Blueprint $table) {
                $table->string('odata_operation', 32)->nullable()->after('cost');
                $table->string('odata_basis_key', 36)->nullable()->after('odata_operation');
                $table->string('odata_contract_key', 36)->nullable()->after('odata_basis_key');
            });
        }

        if (Schema::hasTable('services') && Schema::hasColumn('services', 'odata_basis_key')) {
            // Электроэнергия — через договор «Электроэнергия» и операцию «Прочие расчеты с контрагентами»
            DB::table('services')
                ->where(Service::TYPE, ServiceTypeEnum::ELECTRIC_TARIFF->value)
                ->update([
                    Service::ODATA_OPERATION    => 'ПрочееРасчетыСКонтрагентами',
                    Service::ODATA_BASIS_KEY    => '217cb656-9e50-11f1-8d4a-fa163ec23a57',
                    Service::ODATA_CONTRACT_KEY => 'c33ef7d8-a170-11f1-8d4a-fa163ec23a57',
                ]);

            // Членские взносы — основание «Членские взносы»
            DB::table('services')
                ->where(Service::TYPE, ServiceTypeEnum::MEMBERSHIP_FEE->value)
                ->update([
                    Service::ODATA_BASIS_KEY => 'f2bf9c16-9e4f-11f1-8d4a-fa163ec23a57',
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'odata_operation')) {
            Schema::table('services', static function (Blueprint $table) {
                $table->dropColumn([
                    'odata_operation',
                    'odata_basis_key',
                    'odata_contract_key',
                ]);
            });
        }
    }
};
