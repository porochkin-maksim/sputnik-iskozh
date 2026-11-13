<?php declare(strict_types=1);

namespace App\Listeners\Infra;

use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Log;

/**
 * Запросы к внешним системам (1С OData, ВТБ) в канале integrations.
 *
 * Тело запроса и query-строка не пишутся никогда: там передаются логины, пароли и токены.
 */
class LogIntegrationRequestListener
{
    private const string CHANNEL             = 'integrations';
    private const int    RESPONSE_MAX_LENGTH = 2000;

    /**
     * @return array<class-string, string>
     */
    public function subscribe(): array
    {
        return [
            ResponseReceived::class => 'responseReceived',
            ConnectionFailed::class => 'connectionFailed',
        ];
    }

    public function responseReceived(ResponseReceived $event): void
    {
        $status  = $event->response->status();
        $context = [
            ...$this->describe($event->request),
            'status'      => $status,
            'duration_ms' => (int) round(($event->response->transferStats?->getTransferTime() ?? 0) * 1000),
        ];

        if ($status < 400) {
            Log::channel(self::CHANNEL)->info('Запрос выполнен', $context);

            return;
        }

        Log::channel(self::CHANNEL)->warning('Запрос вернул ошибку', [
            ...$context,
            'response' => mb_substr($event->response->body(), 0, self::RESPONSE_MAX_LENGTH),
        ]);
    }

    public function connectionFailed(ConnectionFailed $event): void
    {
        Log::channel(self::CHANNEL)->error('Соединение не удалось', [
            ...$this->describe($event->request),
            'error' => $event->exception->getMessage(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Request $request): array
    {
        $url = parse_url($request->url());

        return [
            'method' => $request->method(),
            'host'   => $url['host'] ?? null,
            'path'   => $url['path'] ?? '/',
        ];
    }
}
