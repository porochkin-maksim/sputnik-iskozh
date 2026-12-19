<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('invoices', 'rounding')) {
            Schema::table('invoices', static function (Blueprint $table) {
                $table->decimal('rounding')->default(0.00)->after('debt');
            });
        }

        $this->runIfAvailable('billing:migrate-transactions');

        $periodIds = DB::table('periods')->whereNull('deleted_at')->orderBy('id')->pluck('id');

        foreach ($periodIds as $periodId) {
            $this->runIfAvailable('billing:period:truncate', ['--period' => (string) $periodId, '--force' => true]);
            $this->runIfAvailable('billing:invoices:recalc', ['--period' => (string) $periodId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'rounding')) {
            Schema::table('invoices', static function (Blueprint $table) {
                $table->dropColumn('rounding');
            });
        }
    }

    private function runIfAvailable(string $command, array $parameters = []): void
    {
        if (!isset(Artisan::all()[$command])) {
            return;
        }

        echo "→ {$command}\n";
        try {
            Artisan::call($command, $parameters);
            echo Artisan::output();
        }
        catch (\Throwable) {
        }
    }
};
