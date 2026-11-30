<?php

use App\Http\Middleware\ClearEnvSp3UnlockOutside;
use App\Http\Middleware\ConfigureDeviceSession;
use App\Http\Middleware\DetectSuspiciousRequests;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MaskPiiResponse;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShareMenus;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureProfileIsCompleted;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxiesEnv = env('TRUSTED_PROXIES');
        $trustedProxies = is_string($trustedProxiesEnv) && trim($trustedProxiesEnv) !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $trustedProxiesEnv))))
            : ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

        $middleware->trustProxies(at: $trustedProxies);
        $middleware->redirectGuestsTo(fn () => url('/login'));
        $middleware->redirectUsersTo(fn () => url('/settings/profile'));
        $middleware->validateCsrfTokens(except: [
            'line/webhook',
            'organization-chat/api',
            'api/im/agent/*',
            'api/hosxp/*',
            'api/firewall/security-audit/ingest',
            'settings/vn-script/view/*/ack',
        ]);
        
        $middleware->prepend(\App\Http\Middleware\RedirectSubdirectoryOnDocumentRoot::class);
        $middleware->append(SecurityHeaders::class);

        $middleware->web(
            prepend: [
                ConfigureDeviceSession::class,
            ],
            append: [
                SetLocale::class,
                HandleInertiaRequests::class,
                AddLinkHeadersForPreloadedAssets::class,
                ShareMenus::class,
                ClearEnvSp3UnlockOutside::class,
                DetectSuspiciousRequests::class,
                MaskPiiResponse::class,
            ],
        );

        // Append EnsureProfileIsCompleted after auth middleware
        $middleware->appendToGroup('auth', [
            EnsureProfileIsCompleted::class,
            EnsurePasswordChanged::class,
        ]);

        $middleware->alias([
            'menu.permission' => CheckMenuPermission::class,
            'profile.completed' => EnsureProfileIsCompleted::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
