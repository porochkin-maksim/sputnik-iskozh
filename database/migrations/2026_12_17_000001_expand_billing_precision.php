<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeScale(24, 6);
    }

    public function down(): void
    {
        $this->changeScale(20, 2);
    }

    private function changeScale(int $precision, int $scale): void
    {
        DB::statement("ALTER TABLE services MODIFY cost DECIMAL($precision, $scale) NOT NULL DEFAULT 0");
        DB::statement("ALTER TABLE claims MODIFY tariff DECIMAL($precision, $scale) NOT NULL DEFAULT 0,
            MODIFY quantity DECIMAL($precision, $scale) NULL");
    }
};
