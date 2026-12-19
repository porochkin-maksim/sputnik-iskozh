<?php

namespace App\Http;

use App\Http\Middleware\Enums\MiddlewareNames;
use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \App\Http\Middleware\AssignRequestContext::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,

            \App\Http\Middleware\MinifyMiddleware::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class . ':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used instead of class names to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        MiddlewareNames::AUTH             => \App\Http\Middleware\Authenticate::class,
        MiddlewareNames::AUTH_BASIC       => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        MiddlewareNames::AUTH_SESSION     => \Illuminate\Session\Middleware\AuthenticateSession::class,
        MiddlewareNames::CACHE_HEADERS    => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        MiddlewareNames::CAN              => \Illuminate\Auth\Middleware\Authorize::class,
        MiddlewareNames::GUEST            => \App\Http\Middleware\RedirectIfAuthenticated::class,
        MiddlewareNames::PASSWORD_CONFIRM => \Illuminate\Auth\Middleware\RequirePassword::class,
        MiddlewareNames::PRECOGNITIVE     => \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        MiddlewareNames::SIGNED           => \App\Http\Middleware\ValidateSignature::class,
        MiddlewareNames::THROTTLE         => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        MiddlewareNames::VERIFIED         => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        MiddlewareNames::ADMIN             => \App\Http\Middleware\AdminMiddleware::class,
        MiddlewareNames::TREASURY          => \App\Http\Middleware\TreasuryMiddleware::class,
    ];
}
