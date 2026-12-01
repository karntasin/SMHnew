<?php

namespace App\Http\Middleware;

use App\Support\MobileDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfigureDeviceSession
{
    /**
     * ปรับพฤติกรรม Session Cookie ตามอุปกรณ์:
     * - Windows: ให้ expire_on_close = true (เมื่อปิดหน้าต่างเบราว์เซอร์แล้ว Session หมดอายุ/Logout อัตโนมัติ)
     * - Android / Apple: ให้ expire_on_close = false (คง Session และ Remember Cookie ต่อเนื่องจนกว่าจะ Logout)
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (MobileDevice::isWindows($request)) {
            config(['session.expire_on_close' => true]);
        } elseif (MobileDevice::isAndroidOrApple($request)) {
            config(['session.expire_on_close' => false]);
        }

        return $next($request);
    }
}
