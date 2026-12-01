/**
 * ตรวจจับแพลตฟอร์มอุปกรณ์ฝั่ง Client เพื่อใช้ตั้งค่าการจดจำการเข้าสู่ระบบอัตโนมัติ
 * - android / apple (iPhone, iPad, iPod, Mac): จดจำการเข้าสู่ระบบอัตโนมัติจนกว่าจะ Logout
 * - null (Windows / อื่นๆ): ใช้พฤติกรรมปกติ (Logout อัตโนมัติเมื่อปิดหน้าต่างเบราว์เซอร์)
 */
export type MobilePlatform = 'android' | 'apple' | null;

export function detectPersistentPlatform(): MobilePlatform {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return null;
    }

    const ua = navigator.userAgent.toLowerCase();

    if (ua.includes('android')) {
        return 'android';
    }

    if (/iphone|ipad|ipod|macintosh|mac os x/.test(ua)) {
        return 'apple';
    }

    // เผื่อกรณี iPadOS Desktop Mode
    if (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) {
        return 'apple';
    }

    return null;
}

export function isPersistentAuthDevice(): boolean {
    return detectPersistentPlatform() !== null;
}
