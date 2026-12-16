<?php declare(strict_types=1);

namespace App\Providers;

use App\Listeners\Account\DispatchImportAccountsSaveListener;
use App\Listeners\Billing\DispatchImportPaymentsSaveListener;
use App\Listeners\Billing\DispatchRegularPeriodInvoiceBatchListener;
use App\Listeners\User\DispatchImportUsersSaveListener;
use App\Listeners\CounterHistory\DispatchCounterHistoriesLinkedCheckClaimListener;
use App\Listeners\CounterHistory\DispatchCheckClaimForCounterChangeListener;
use App\Listeners\HelpDesk\SendTicketCreatedNotificationListener;
use App\Listeners\HistoryChanges\DispatchCreateHistoryJobListener;
use App\Listeners\Infra\LogIntegrationRequestListener;
use App\Listeners\Infra\LogJobLifecycleListener;
use App\Listeners\LogSentEmailListener;
use Core\Domains\Account\Events\ImportAccountsSaveRequested;
use Core\Domains\Billing\Events\ImportPaymentsSaveRequested;
use Core\Domains\Billing\Events\RegularPeriodInvoiceBatchRequested;
use Core\Domains\User\Events\ImportUsersSaveRequested;
use Core\Domains\CounterHistory\Events\CounterHistoryConfirmed;
use Core\Domains\CounterHistory\Events\CounterHistoriesLinked;
use Core\Domains\HelpDesk\Events\TicketCreated;
use Core\Domains\HistoryChanges\Events\HistoryChangesSaveRequested;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Auth\Events\Login;
use App\Listeners\LogSuccessfulLogin;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        \Core\Domains\Billing\Events\PaymentExportFailed::class => [\App\Listeners\Billing\DispatchPaymentExportFailed::class],
        \Core\Domains\Billing\Events\UnverifiedPaymentCreated::class => [\App\Listeners\Billing\DispatchUnverifiedPaymentCreated::class],
        Registered::class                         => [
            SendEmailVerificationNotification::class,
        ],
        Login::class                              => [
            LogSuccessfulLogin::class,
        ],
        MessageSent::class                        => [
            LogSentEmailListener::class,
        ],
        TicketCreated::class                      => [
            SendTicketCreatedNotificationListener::class,
        ],
        CounterHistoryConfirmed::class            => [
            DispatchCheckClaimForCounterChangeListener::class,
        ],
        CounterHistoriesLinked::class             => [
            DispatchCounterHistoriesLinkedCheckClaimListener::class,
        ],
        ImportPaymentsSaveRequested::class        => [
            DispatchImportPaymentsSaveListener::class,
        ],
        RegularPeriodInvoiceBatchRequested::class => [
            DispatchRegularPeriodInvoiceBatchListener::class,
        ],
        ImportUsersSaveRequested::class           => [
            DispatchImportUsersSaveListener::class,
        ],
        ImportAccountsSaveRequested::class        => [
            DispatchImportAccountsSaveListener::class,
        ],
        HistoryChangesSaveRequested::class        => [
            DispatchCreateHistoryJobListener::class,
        ],
    ];

    /**
     * Подписчики на группы событий инфраструктуры (очередь, HTTP-клиент).
     *
     * @var array<int, class-string>
     */
    protected $subscribe = [
        LogJobLifecycleListener::class,
        LogIntegrationRequestListener::class,
    ];

    /**
     * Журнал джобов хранит время старта между событиями одного джоба.
     *
     * @var array<int, class-string>
     */
    public array $singletons = [
        LogJobLifecycleListener::class,
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {

    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
