<?php declare(strict_types=1);

namespace Tests\Feature\Infra;

use App\Mail\Infra\ErrorOccurredEmail;
use Core\Exceptions\ValidationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * Исключение пишется один раз и только в канал errors;
 * ошибки ввода пользователя в лог не попадают.
 */
class ExceptionReportingTest extends TestCase
{
    public function test_unhandled_exception_is_written_once_to_errors_channel_only(): void
    {
        $errors = Mockery::spy(LoggerInterface::class);

        // Любая запись мимо канала errors (в канал по умолчанию) уронит тест
        Log::shouldReceive('channel')->with('errors')->andReturn($errors);

        app(ExceptionHandler::class)->report(new RuntimeException('сломалось'));

        $errors->shouldHaveReceived('error')->once()->withArgs(
            static fn(string $message, array $context): bool => $message === 'сломалось'
                && $context['exceptionType'] === RuntimeException::class,
        );
    }

    public function test_admin_gets_one_email_per_repeated_error_in_production(): void
    {
        Mail::fake();
        Log::shouldReceive('channel')->with('errors')->andReturn(Mockery::spy(LoggerInterface::class));
        $this->app['env'] = 'production';

        $handler = app(ExceptionHandler::class);
        $error   = new RuntimeException('сломалось');

        $handler->report($error);
        $handler->report($error);

        Mail::assertSent(
            ErrorOccurredEmail::class,
            static fn(ErrorOccurredEmail $mail): bool => $mail->hasTo(config('mail.emails.admin')),
        );
        Mail::assertSentCount(1);
    }

    public function test_no_error_email_outside_production(): void
    {
        Mail::fake();
        Log::shouldReceive('channel')->with('errors')->andReturn(Mockery::spy(LoggerInterface::class));

        app(ExceptionHandler::class)->report(new RuntimeException('сломалось'));

        Mail::assertNothingSent();
    }

    public function test_validation_exception_is_not_logged(): void
    {
        Log::shouldReceive('channel')->never();

        app(ExceptionHandler::class)->report(new ValidationException(['field' => ['обязательно']]));
    }
}
