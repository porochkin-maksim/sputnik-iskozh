<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('billing_state')->where('id', 1)->value('activated_at')) {
            $command = 'billing:migrate-allocations';
            if (!isset(Artisan::all()[$command])) {
                throw new RuntimeException('Для незавершённого переноса требуется команда ' . $command);
            }

            $status = Artisan::call($command, ['--force' => true]);
            echo Artisan::output();
            if ($status !== 0 || !DB::table('billing_state')->where('id', 1)->value('activated_at')) {
                throw new RuntimeException('Перенос данных биллинга не завершён');
            }
        }

        if (Schema::hasColumn('accounts', 'balance')) {
            Schema::table('accounts', static fn(Blueprint $table) => $table->dropColumn('balance'));
        }
    }

    public function down(): void
    {
        // Перенесённые списания и события остаются источником истории.
    }
};
