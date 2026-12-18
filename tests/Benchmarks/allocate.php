<?php declare(strict_types=1);

use Core\App\Billing\Allocation\AllocateAllCommand;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('testing') || DB::connection()->getDatabaseName() !== 'testing') {
    throw new RuntimeException('Требуется тестовая база');
}
$command = app(AllocateAllCommand::class);
DB::enableQueryLog();
$gate = fopen($argv[2], 'r');
fwrite(STDERR, "READY\n");
if (!flock($gate, LOCK_SH)) {
    exit(1);
}
$start = hrtime(true);
$command->execute((int) $argv[1]);
echo json_encode([$start, hrtime(true), count(DB::getQueryLog())], JSON_THROW_ON_ERROR);
