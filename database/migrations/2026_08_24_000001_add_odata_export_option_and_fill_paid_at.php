<?php declare(strict_types=1);

use App\Models\Billing\Payment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getSchemaBuilder()->hasTable('options') && DB::table('options')->where('id', 4)->doesntExist()) {
            DB::table('options')->insert([
                'id'   => 4,
                'data' => json_encode(['date' => null]),
            ]);
        }

        if (DB::getSchemaBuilder()->hasTable('payments') && DB::getSchemaBuilder()->hasColumn('payments', 'paid_at')) {
            DB::statement('UPDATE payments SET paid_at = created_at WHERE paid_at IS NULL');
        }
    }

    public function down(): void
    {
        if (DB::getSchemaBuilder()->hasTable('options')) {
            DB::table('options')->where('id', 4)->delete();
        }
    }
};