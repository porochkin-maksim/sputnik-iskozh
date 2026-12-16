<?php declare(strict_types=1);

namespace App\Listeners\Billing;

use App\Jobs\Billing\NotifyAboutNewUnverifiedPaymentJob;
use Core\Domains\Billing\Events\UnverifiedPaymentCreated;

final class DispatchUnverifiedPaymentCreated
{
    public function handle(UnverifiedPaymentCreated $event): void
    {
        NotifyAboutNewUnverifiedPaymentJob::dispatch($event->id)->afterCommit();
    }
}
