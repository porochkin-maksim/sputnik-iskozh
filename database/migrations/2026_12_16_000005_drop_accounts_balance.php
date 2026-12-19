<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('billing_state')->where('id', 1)->value('activated_at') && Schema::hasColumn('accounts', 'balance')) {
            Schema::table('accounts', static fn(Blueprint $table) => $table->dropColumn('balance'));
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('accounts', 'balance')) {
            Schema::table('accounts', static fn(Blueprint $table) => $table->decimal('balance', 20, 2)->default(0));
        }
    }
};
