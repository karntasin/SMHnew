<?php

namespace App\Support;

use Illuminate\Http\Request;

class MobileDevice
{
    /**
     * ตรวจจับว่าเป็นอุปกรณ์ Android หรือ Apple (iPhone, iPad, iPod, Mac/macOS)
     * เพื่อเปิดใช้งานจดจำการเข้าสู่ระบบอัตโนมัติจนกว่าผู้ใช้จะกด Logout
     */
    public static function isAndroidOrApple(Request $request): bool
    {
        $platform = strtolower(trim((string) (
            $request->input('mobile_platform')
            ?: $request->header('X-Device-Platform', '')
        )));

        if (in_array($platform, ['android', 'apple'], true)) {
            return true;
        }

        $ua = strtolower((string) $request->userAgent());
        if ($ua === '') {
            return false;
        }

        // Android
        if (str_contains($ua, 'android')) {
            return true;
        }

        // Apple (iOS, iPadOS, macOS / Macintosh)
        if (preg_match('/iphone|ipad|ipod|macintosh|mac os x/i', $ua) === 1) {
            return true;
        }

        return false;
    }

    /**
     * ตรวจจับว่าเป็นระบบปฏิบัติการ Windows (ซึ่งต้องการให้ logout อัตโนมัติเมื่อปิดหน้าต่างเบราว์เซอร์)
     */
    public static function isWindows(Request $request): bool
    {
        if (self::isAndroidOrApple($request)) {
            return false;
        }

        $ua = strtolower((string) $request->userAgent());

        return $ua !== '' && str_contains($ua, 'windows');
    }
}
