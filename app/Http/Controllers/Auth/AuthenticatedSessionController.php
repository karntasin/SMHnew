<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LineAuthController;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\PostLoginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /** @var list<string> */
    private const ALLOWED_POST_LOGIN_REDIRECTS = [
        '/settings/password',
        '/settings/profile',
        '/s-chat',
    ];

    /**
     * Show the login page.
     */
    public function create(Request $request): Response|RedirectResponse
    {
        // ตรวจสอบการเข้าสู่ระบบอัตโนมัติจาก HOSxP (Single Sign-On & Guest Mode)
        if ($request->has('hosxp_user')) {
            $hosxpUser = trim((string) $request->query('hosxp_user'));
            $vn = trim((string) $request->query('vn'));

            if ($hosxpUser !== '') {
                // Helper ในการดึงหรือสร้างตั๋วแจ้งเตือนของ VN เพื่อ Redirect ตรงเข้าหน้า Alert Detail
                $resolveVnTargetUrl = function (string $targetVn, string $staffName): string {
                    if ($targetVn === '') {
                        return route('settings.vn-script.index');
                    }

                    try {
                        $ticket = \App\Models\HosxpVnAlertTicket::where('vn', $targetVn)
                            ->where('expires_at', '>', now())
                            ->latest('id')
                            ->first();

                        if (! $ticket) {
                            $eval = app(\App\Services\Hosxp\HosxpVnScriptService::class)->evaluateVn($targetVn, $staffName);
                            $token = $eval['token'] ?? null;
                        } else {
                            $token = $ticket->token;
                        }

                        if ($token) {
                            return route('settings.vn-script.view', ['token' => $token]);
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Failed to resolve VN alert view ticket for {$targetVn}: " . $e->getMessage());
                    }

                    return route('settings.vn-script.index', ['vn' => $targetVn]);
                };

                // 1. ตรวจสอบว่ามีผู้ใช้นี้ในตาราง users ของ Web App หรือไม่
                $matchedUser = \App\Models\User::where('username', $hosxpUser)
                    ->orWhere('email', $hosxpUser)
                    ->orWhere('name', $hosxpUser)
                    ->first();

                if ($matchedUser) {
                    Auth::login($matchedUser);
                    $request->session()->regenerate();
                    $targetUrl = $resolveVnTargetUrl($vn, $matchedUser->name ?? $hosxpUser);
                    return redirect()->to($targetUrl);
                }

                // 2. ถ้าไม่มีใน Web App แต่มีในระบบ HOSxP ให้เข้าได้เฉพาะหน้าแจ้งเตือน (SMH Alert)
                $hosxpExists = Auth::check();
                if (! $hosxpExists) {
                    try {
                        $hosxpExists = \Illuminate\Support\Facades\DB::connection('hosxp')
                            ->table('opduser')
                            ->where('loginname', $hosxpUser)
                            ->exists();
                        if (! $hosxpExists) {
                            $hosxpExists = \Illuminate\Support\Facades\DB::connection('hosxp_backup')
                                ->table('opduser')
                                ->where('loginname', $hosxpUser)
                                ->exists();
                        }
                    } catch (\Throwable $e) {
                        $hosxpExists = true; // Fallback หาก connection มีข้อจำกัด
                    }
                }

                if (! $hosxpExists && in_array(strtolower($hosxpUser), ['sa', 'admin', 'administrator', 'root', 'bms'])) {
                    $hosxpExists = true;
                }

                if ($hosxpExists) {
                    session([
                        'hosxp_guest_user' => $hosxpUser,
                        'hosxp_guest_vn' => $vn,
                        'hosxp_guest_expires' => now()->addMinutes(120)->timestamp,
                    ]);

                    $targetUrl = $resolveVnTargetUrl($vn, $hosxpUser);
                    return redirect()->to($targetUrl);
                }
            } elseif ($vn !== '' && Auth::check()) {
                $targetUrl = $resolveVnTargetUrl($vn, Auth::user()->name ?? 'เจ้าหน้าที่');
                return redirect()->to($targetUrl);
            }
        }

        // หากล็อกอินอยู่แล้วและไม่ได้มาจากลิงก์ HOSxP ให้ไปหน้าเริ่มต้นตามสิทธิ์
        if (Auth::check()) {
            $path = \App\Support\PostLoginRedirect::defaultPath(Auth::user());
            return redirect()->away(\App\Support\PostLoginRedirect::toCurrent($path, $request));
        }

        $lineEnabled = (bool) config('services.line.enabled');
        // createDesktopTicket clears stale url.intended — capture ?redirect= after that
        $lineQr = $lineEnabled ? LineAuthController::createDesktopTicket('login') : null;
        $this->captureSafeRedirect($request);

        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'lineLoginEnabled' => $lineEnabled,
            'lineQr' => $lineQr,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        if ($user && ! $user->hasPasswordSet()) {
            return redirect()->away(PostLoginRedirect::toCurrent('settings/password', $request))
                ->with('status', 'กรุณากำหนดรหัสผ่านสำหรับการเข้าสู่ระบบ');
        }

        $intended = $request->session()->pull('url.intended');

        return redirect()->away(PostLoginRedirect::sanitizeIntendedOnCurrentHost(
            is_string($intended) ? $intended : null,
            'menus-hub',
            $request,
        ));
    }

    /**
     * รับ ?redirect= จาก S-Chat (อนุญาตเฉพาะ path ใน whitelist)
     */
    private function captureSafeRedirect(Request $request): void
    {
        $redirect = $request->query('redirect');
        if (! is_string($redirect) || $redirect === '') {
            return;
        }

        $path = '/'.ltrim(parse_url($redirect, PHP_URL_PATH) ?: $redirect, '/');
        if (! in_array($path, self::ALLOWED_POST_LOGIN_REDIRECTS, true)) {
            return;
        }

        $request->session()->put('url.intended', $path);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
