<?php declare(strict_types=1);

namespace Tests\Feature\Infra;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use LogicException;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;
use Tests\Support\Jobs\PlainProbeJob;
use Tests\TestCase;

/**
 * Каждый тип событий пишется в свой канал.
 */
class LogChannelsTest extends TestCase
{
    public function test_successful_job_is_journaled_in_queue_channel(): void
    {
        $queue = $this->spyChannel('queue');

        PlainProbeJob::dispatch();

        $queue->shouldHaveReceived('info')->with('Джоб запущен', Mockery::on(
            static fn(array $context): bool => $context['job'] === PlainProbeJob::class && $context['attempt'] === 1,
        ))->once();
        $queue->shouldHaveReceived('info')->with('Джоб выполнен', Mockery::on(
            static fn(array $context): bool => $context['job'] === PlainProbeJob::class && $context['duration_ms'] >= 0,
        ))->once();
        $queue->shouldNotHaveReceived('error');
    }

    public function test_failed_job_is_journaled_with_error(): void
    {
        $queue = $this->spyChannel('queue');

        try {
            PlainProbeJob::dispatch(true);
            $this->fail('синхронная очередь должна пробросить ошибку джоба');
        }
        catch (LogicException) {
        }

        $queue->shouldHaveReceived('error')->with('Джоб упал', Mockery::on(
            static fn(array $context): bool => $context['job'] === PlainProbeJob::class
                && $context['error'] === 'джоб сломался'
                && $context['duration_ms'] >= 0,
        ))->once();
        $queue->shouldNotHaveReceived('info', ['Джоб выполнен', Mockery::any()]);
    }

    public function test_integration_request_is_logged_without_secrets(): void
    {
        $integrations = $this->spyChannel('integrations');

        Http::fake(['bank.example/*' => Http::response('ok', 200)]);

        Http::asForm()->post('https://bank.example/payment/register.do?token=SECRET-QUERY', [
            'password' => 'SECRET-BODY',
        ]);

        $integrations->shouldHaveReceived('info')->withArgs(
            static fn(string $message, array $context): bool => $context['method'] === 'POST'
                && $context['host'] === 'bank.example'
                && $context['path'] === '/payment/register.do'
                && $context['status'] === 200
                && ! str_contains(json_encode([$message, $context]), 'SECRET'),
        )->once();
    }

    public function test_integration_error_response_is_logged_with_truncated_body(): void
    {
        $integrations = $this->spyChannel('integrations');

        Http::fake(['bank.example/*' => Http::response(str_repeat('я', 5000), 500)]);

        Http::get('https://bank.example/status');

        $integrations->shouldHaveReceived('warning')->withArgs(
            static fn(string $message, array $context): bool => $context['status'] === 500
                && mb_strlen($context['response']) <= 2100,
        )->once();
    }

    public function test_integration_connection_failure_is_logged(): void
    {
        $integrations = $this->spyChannel('integrations');

        Http::fake(['bank.example/*' => Http::failedConnection('timeout')]);

        try {
            Http::get('https://bank.example/status');
            $this->fail('обрыв соединения должен дойти до вызывающего');
        }
        catch (ConnectionException) {
        }

        $integrations->shouldHaveReceived('error')->withArgs(
            static fn(string $message, array $context): bool => $context['host'] === 'bank.example'
                && $context['path'] === '/status',
        )->once();
    }

    public function test_web_request_gets_id_shared_with_log_context(): void
    {
        Route::middleware('web')->get('/_probe/request-context', static fn(): string => (string) Context::get('request_id'));

        $response = $this->get('/_probe/request-context');

        $requestId = $response->headers->get('X-Request-Id');

        $this->assertNotEmpty($requestId);
        $this->assertSame($requestId, $response->getContent());
    }

    private function spyChannel(string $name): MockInterface&LoggerInterface
    {
        $channel = Mockery::spy(LoggerInterface::class);

        Log::shouldReceive('channel')->with($name)->andReturn($channel);

        return $channel;
    }
}
