<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict internal /dev/* maintenance routes to localhost or authenticated Super Admin/Admin users.
 */
class RestrictDevRouteAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $remoteIp = (string) $request->server('REMOTE_ADDR', '');
        $clientIp = (string) $request->ip();

        if (in_array($remoteIp, ['127.0.0.1', '::1'], true) && in_array($clientIp, ['127.0.0.1', '::1'], true)) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->hasAnyRole(['Super Admin', 'Admin', 'admin'])) {
            return $next($request);
        }

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthorized'], 401)
                : redirect()->route('login');
        }

        abort(403, 'ไม่มีสิทธิ์เข้าถึงเส้นทางสำหรับผู้ดูแลระบบ (/dev/*)');
    }
}
