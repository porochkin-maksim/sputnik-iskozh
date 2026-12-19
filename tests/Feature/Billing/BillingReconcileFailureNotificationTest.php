<?php declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Jobs\Billing\NotifyAboutBillingReconcileFailureJob;
use App\Services\Queue\QueueEnum;
use Core\App\Billing\Reconciliation\NotifyAboutBillingReconcileFailureCommand;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BillingReconcileFailureNotificationTest extends TestCase
{
    public function test_failed_scheduled_reconcile_logs_and_dispatches_notification(): void
    {
        Queue::fake();
        Log::shouldReceive('critical')
            ->once()
            ->with('Расхождения в биллинге, проверьте billing:reconcile')
        ;

        $event = $this->reconcileEvent();
        $event->exitCode = 1;
        $event->callAfterCallbacks($this->app);

        Queue::assertPushedOn(
            QueueEnum::DEFAULT->value,
            NotifyAboutBillingReconcileFailureJob::class,
        );
    }

    public function test_successful_scheduled_reconcile_does_not_notify(): void
    {
        Queue::fake();
        Log::shouldReceive('critical')->never();

        $event = $this->reconcileEvent();
        $event->exitCode = 0;
        $event->callAfterCallbacks($this->app);

        Queue::assertNotPushed(NotifyAboutBillingReconcileFailureJob::class);
    }

    public function test_job_executes_notification_command(): void
    {
        $command = $this->createMock(NotifyAboutBillingReconcileFailureCommand::class);
        $command->expects($this->once())->method('execute');

        new NotifyAboutBillingReconcileFailureJob()->handle($command);
    }

    private function reconcileEvent(): Event
    {
        $events = app(Schedule::class)->events();

        foreach ($events as $event) {
            if (str_contains((string) $event->command, 'billing:reconcile')) {
                return $event;
            }
        }

        $this->fail('В расписании нет задания billing:reconcile');
    }
}
