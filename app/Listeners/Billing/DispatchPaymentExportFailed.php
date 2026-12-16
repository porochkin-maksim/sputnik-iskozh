<?php declare(strict_types=1);

namespace App\Listeners\Billing;

use App\Jobs\Billing\NotifyAboutODataExportErrorJob;
use Core\Domains\Billing\Events\PaymentExportFailed;

final class DispatchPaymentExportFailed
{
    public function handle(PaymentExportFailed $event): void
    {
        NotifyAboutODataExportErrorJob::dispatch($event->id)->afterCommit();
    }
}
