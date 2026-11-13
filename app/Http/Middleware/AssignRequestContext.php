<?php declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Метка запроса: id запроса и пользователя попадают в каждую запись всех каналов логов
 * и переносятся в джобы, поставленные из этого запроса.
 */
class AssignRequestContext
{
    public const string HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();

        Context::add('request_id', $requestId);
        Context::add('user_id', $request->user()?->getAuthIdentifier());

        $response = $next($request);

        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }
}
