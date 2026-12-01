<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hosxp\HosxpSsoService;
use App\Support\PostLoginRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * จัดการการเข้าสู่ระบบอัตโนมัติจาก HOSxP v3
 * - แผน 1: /hosxp-home (สำหรับปุ่ม Homepage / sys_var.welcome_page)
 * - แผน 2: /hosxp-sso (สำหรับปุ่ม/เมนูเฉพาะผ่าน Pascal Script + ShellExecute)
 */
class HosxpSsoController extends Controller
{
    public function __construct(
        private readonly HosxpSsoService $hosxpSso,
    ) {}

    /**
     * แผน 1: ปุ่ม Homepage ใน HOSxP v3 (ตรวจสอบจาก IP เครื่องใน onlineuser)
     */
    public function home(Request $request): RedirectResponse|View
    {
        if ($request->query('mode') === 'launcher') {
            return $this->renderLauncher($request);
        }

        if (Auth::check()) {
            return $this->redirectToTarget(Auth::user(), $request);
        }

        $result = $this->hosxpSso->authenticateFromIp((string) $request->ip());

        return $this->handleAuthResult($request, $result);
    }

    /**
     * แผน 2 & แผน 3: เมนูพิเศษ / ปุ่ม CF ใน HOSxP v3 (เปิด Browser ภายนอกพร้อม ?hosxp_user=)
     */
    public function sso(Request $request): RedirectResponse
    {
        $target = $this->sanitizeTargetPath($request->query('target'));
        $vn = $this->sanitizeVn($request->query('vn'));
        if ($target !== null && $vn !== null && ! str_contains($target, 'vn=')) {
            $target .= (str_contains($target, '?') ? '&' : '?').'vn='.urlencode($vn);
        }

        $hosxpUser = trim((string) $request->query('hosxp_user', ''));

        if (Auth::check()) {
            if ($hosxpUser === '') {
                return $this->redirectToTarget(Auth::user(), $request, $target);
            }

            $result = $this->hosxpSso->authenticateFromIp((string) $request->ip(), $hosxpUser);
            if ($result['ok'] && $result['user'] instanceof User) {
                if ((int) Auth::id() !== (int) $result['user']->id) {
                    Auth::login($result['user']);
                    $request->session()->regenerate();
                }

                return $this->redirectToTarget($result['user'], $request, $target);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->handleAuthResult($request, $result, $target);
        }

        $result = $this->hosxpSso->authenticateFromIp(
            (string) $request->ip(),
            $hosxpUser !== '' ? $hosxpUser : null,
        );

        return $this->handleAuthResult($request, $result, $target);
    }

    /**
     * หน้าตรวจสอบสถานะ welcome_page, SYS_SCREEN_FORM, SYS_DOCTOR_FORM (Read-Only) และคู่มือ/สคริปต์ตั้งค่าฝั่ง HOSxP v3
     */
    public function setup(Request $request): View
    {
        $lanBase = rtrim((string) config('app.url'), '/');
        $homeUrl = $lanBase !== '' ? $lanBase.'/hosxp-home' : PostLoginRedirect::toCurrent('hosxp-home', $request);
        $launcherUrl = $homeUrl.'?mode=launcher';
        $ssoBaseUrl = $lanBase !== '' ? $lanBase.'/hosxp-sso' : PostLoginRedirect::toCurrent('hosxp-sso', $request);

        $welcomeStatus = $this->hosxpSso->getWelcomePageStatus($homeUrl, $launcherUrl);
        $cfScriptsStatus = $this->hosxpSso->getCfFormScriptsStatus();

        $pascalScript = implode("\n", [
            'var',
            '  OnlineId, CurrentUser, TargetUrl: string;',
            'begin',
            '  OnlineId := get_onlineid;',
            "  CurrentUser := Trim(vartostr(getsqldata('select kskloginname from onlineuser where onlineid=\"' + OnlineId + '\" limit 1')));",
            "  TargetUrl := '{$ssoBaseUrl}?hosxp_user=' + CurrentUser;",
            "  WinExec('cmd.exe /c start \"\" chrome \"' + TargetUrl + '\"');",
            'end;',
        ]);

        $cfScreenPascalScript = implode("\n", [
            'var',
            '  OnlineId, CurrentUser, TargetUrl: string;',
            'begin',
            '  OnlineId := get_onlineid;',
            "  CurrentUser := Trim(vartostr(getsqldata('select kskloginname from onlineuser where onlineid=\"' + OnlineId + '\" limit 1')));",
            "  TargetUrl := '{$ssoBaseUrl}?hosxp_user=' + CurrentUser;",
            "  WinExec('cmd.exe /c start \"\" chrome \"' + TargetUrl + '\"');",
            'end;',
        ]);

        $cfDoctorPascalScript = implode("\n", [
            'var',
            '  OnlineId, CurrentUser, TargetUrl: string;',
            '  f: TForm;',
            '  img: TImage;',
            '  cv: TCanvas;',
            '  btHub, btIpd, btClose: TButton;',
            '  fresult: Integer;',
            'begin',
            '  OnlineId := get_onlineid;',
            "  CurrentUser := Trim(vartostr(getsqldata('select kskloginname from onlineuser where onlineid=\"' + OnlineId + '\" limit 1')));",
            '',
            '  f := TForm.Create(nil);',
            '  try',
            "    f.Caption := 'SMH Smart Hospital - เมนูเชื่อมต่อ Web App';",
            '    f.Position := poScreenCenter;',
            '    f.BorderStyle := bsDialog;',
            '    f.Width := 460;',
            '    f.Height := 340;',
            '    f.Color := $00F9F5F1;',
            "    f.Font.Name := 'Tahoma';",
            '    f.Font.Charset := 222;',
            '',
            '    img := TImage.Create(f);',
            '    img.Parent := f;',
            '    img.Left := 0;',
            '    img.Top := 0;',
            '    img.Width := f.ClientWidth;',
            '    img.Height := f.ClientHeight;',
            '    img.Picture.Bitmap.Width := f.ClientWidth;',
            '    img.Picture.Bitmap.Height := f.ClientHeight;',
            '    cv := img.Picture.Bitmap.Canvas;',
            "    cv.Font.Name := 'Tahoma';",
            '    cv.Font.Charset := 222;',
            '',
            '    // พื้นหลังหน้าต่าง',
            '    cv.Brush.Color := $00F9F5F1;',
            '    cv.FillRect(Rect(0, 0, f.ClientWidth, f.ClientHeight));',
            '',
            '    // แถบ Header สีน้ำเงินเข้มโรงพยาบาล',
            '    cv.Brush.Color := $00814C0F;',
            '    cv.FillRect(Rect(0, 0, f.ClientWidth, 74));',
            '    cv.Font.Color := clWhite;',
            '    cv.Font.Size := 13;',
            '    cv.Font.Style := fsBold;',
            "    cv.TextOut(20, 14, 'SMH Smart Hospital (Web App)');",
            '    cv.Font.Size := 9;',
            '    cv.Font.Style := [];',
            '    cv.Font.Color := $00FDE6BA;',
            "    cv.TextOut(20, 42, 'ผู้ใช้งาน HOSxP: ' + CurrentUser + '  (เข้าสู่ระบบอัตโนมัติ)');",
            '',
            '    // การ์ดที่ 1: Hub Menu',
            '    cv.Brush.Color := clWhite;',
            '    cv.Pen.Color := $00E1D5CB;',
            '    cv.Rectangle(18, 90, f.ClientWidth - 18, 166);',
            '    cv.Brush.Color := $00C78402;',
            '    cv.FillRect(Rect(18, 90, 24, 166));',
            '    cv.Brush.Color := clWhite;',
            '    cv.Font.Color := $00695547;',
            '    cv.Font.Size := 9;',
            "    cv.TextOut(34, 98, 'ศูนย์รวมเมนูหลักและโมดูลทั้งหมดของโรงพยาบาล');",
            '',
            '    // การ์ดที่ 2: IPD',
            '    cv.Brush.Color := clWhite;',
            '    cv.Pen.Color := $00E1D5CB;',
            '    cv.Rectangle(18, 178, f.ClientWidth - 18, 254);',
            '    cv.Brush.Color := $00699605;',
            '    cv.FillRect(Rect(18, 178, 24, 254));',
            '    cv.Brush.Color := clWhite;',
            '    cv.Font.Color := $00695547;',
            '    cv.Font.Size := 9;',
            "    cv.TextOut(34, 186, 'ระบบบริหารจัดการผู้ป่วยใน (IPD Dashboard)');",
            '',
            '    btHub := TButton.Create(f);',
            '    btHub.Parent := f;',
            "    btHub.Caption := '1. เปิดหน้า Hub Menu (หน้าหลัก)';",
            '    btHub.Left := 34;',
            '    btHub.Top := 118;',
            '    btHub.Width := f.ClientWidth - 68;',
            '    btHub.Height := 38;',
            "    btHub.Font.Name := 'Tahoma';",
            '    btHub.Font.Charset := 222;',
            '    btHub.Font.Size := 10;',
            '    btHub.Font.Style := fsBold;',
            '    btHub.Default := True;',
            '    btHub.ModalResult := mrYes;',
            '',
            '    btIpd := TButton.Create(f);',
            '    btIpd.Parent := f;',
            "    btIpd.Caption := '2. เปิดระบบผู้ป่วยใน (IPD)';",
            '    btIpd.Left := 34;',
            '    btIpd.Top := 206;',
            '    btIpd.Width := f.ClientWidth - 68;',
            '    btIpd.Height := 38;',
            "    btIpd.Font.Name := 'Tahoma';",
            '    btIpd.Font.Charset := 222;',
            '    btIpd.Font.Size := 10;',
            '    btIpd.Font.Style := fsBold;',
            '    btIpd.ModalResult := mrNo;',
            '',
            '    btClose := TButton.Create(f);',
            '    btClose.Parent := f;',
            "    btClose.Caption := 'ปิดหน้าต่างนี้ (Esc)';",
            '    btClose.Left := f.ClientWidth - 168;',
            '    btClose.Top := 268;',
            '    btClose.Width := 150;',
            '    btClose.Height := 32;',
            "    btClose.Font.Name := 'Tahoma';",
            '    btClose.Font.Charset := 222;',
            '    btClose.Font.Size := 9;',
            '    btClose.Cancel := True;',
            '    btClose.ModalResult := mrCancel;',
            '',
            '    fresult := f.ShowModal;',
            '    if fresult = mrYes then',
            '    begin',
            "      TargetUrl := '{$ssoBaseUrl}?hosxp_user=' + CurrentUser;",
            "      WinExec('cmd.exe /c start \"\" chrome \"' + TargetUrl + '\"');",
            '    end',
            '    else if fresult = mrNo then',
            '    begin',
            "      TargetUrl := '{$ssoBaseUrl}?hosxp_user=' + CurrentUser + '&target=/ipd';",
            "      WinExec('cmd.exe /c start \"\" chrome \"' + TargetUrl + '\"');",
            '    end;',
            '  finally',
            '    f.Free;',
            '  end;',
            'end;',
        ]);

        $doctorTis620 = @iconv('UTF-8', 'TIS-620//IGNORE', $cfDoctorPascalScript);
        $hexCfScreenScript = '0x'.strtoupper(bin2hex($cfScreenPascalScript));
        $hexCfDoctorScript = '0x'.strtoupper(bin2hex(is_string($doctorTis620) && $doctorTis620 !== '' ? $doctorTis620 : $cfDoctorPascalScript));

        $cfSqlInstall = implode("\n", [
            '-- 1. สำรองข้อมูลสคริปต์เดิมก่อนแก้ไขทุกครั้ง',
            "CREATE TABLE IF NOT EXISTS sys_app_script_backup_cf AS SELECT * FROM sys_app_script WHERE script_name IN ('SYS_SCREEN_FORM', 'SYS_DOCTOR_FORM');",
            '',
            '-- 2. ติดตั้งปุ่ม CF สำหรับหน้าคัดกรอง (SYS_SCREEN_FORM) และห้องตรวจแพทย์ (SYS_DOCTOR_FORM แบบ 3 ปุ่ม)',
            'REPLACE INTO sys_app_script (app_script_id, script_name, allow_user_run, update_date_time, script_text, script_dfm)',
            'VALUES',
            "  (COALESCE((SELECT app_script_id FROM (SELECT app_script_id FROM sys_app_script WHERE script_name = 'SYS_SCREEN_FORM' LIMIT 1) AS t1), 901), 'SYS_SCREEN_FORM', 'Y', NOW(), {$hexCfScreenScript}, ''),",
            "  (COALESCE((SELECT app_script_id FROM (SELECT app_script_id FROM sys_app_script WHERE script_name = 'SYS_DOCTOR_FORM' LIMIT 1) AS t2), 902), 'SYS_DOCTOR_FORM', 'Y', NOW(), {$hexCfDoctorScript}, '');",
        ]);

        return view('auth.hosxp-sso-setup', [
            'homeUrl' => $homeUrl,
            'launcherUrl' => $launcherUrl,
            'ssoBaseUrl' => $ssoBaseUrl,
            'welcomeStatus' => $welcomeStatus,
            'cfScriptsStatus' => $cfScriptsStatus,
            'pascalScript' => $pascalScript,
            'cfPascalScript' => $cfScreenPascalScript,
            'cfDoctorPascalScript' => $cfDoctorPascalScript,
            'cfSqlInstall' => $cfSqlInstall,
            'clientIp' => (string) $request->ip(),
        ]);
    }

    /**
     * หน้า Launcher ขนาดเบาสำหรับ IE WebBrowser Component ใน HOSxP v3
     */
    private function renderLauncher(Request $request): View
    {
        $ip = (string) $request->ip();
        $online = $this->hosxpSso->resolveOnlineSessionByIp($ip);
        $opdName = null;

        if ($online !== null) {
            $opd = $this->hosxpSso->resolveOpdUserFromOnlineSession($online);
            $opdName = $opd['name'] ?? null;
        }

        $directUrl = PostLoginRedirect::toCurrent('hosxp-home', $request);
        $chromeRegUrl = PostLoginRedirect::toCurrent('hosxp-home/smh-chrome.reg', $request);

        return view('auth.hosxp-home-launch', [
            'chromeUrl' => 'smh-chrome:'.$directUrl,
            'chromeRegUrl' => $chromeRegUrl,
            'opdName' => $opdName,
            'clientIp' => $ip,
        ]);
    }

    /**
     * ดาวน์โหลดไฟล์ .reg สำหรับลงทะเบียน smh-chrome: บน Windows (ใช้ HKCU เพื่อไม่ให้ติดสิทธิ์ Admin)
     */
    public function chromeProtocolReg(): \Illuminate\Http\Response
    {
        $reg = implode("\r\n", [
            'Windows Registry Editor Version 5.00',
            '',
            '[HKEY_CURRENT_USER\Software\Classes\smh-chrome]',
            '@="URL:SMH Chrome Protocol"',
            '"URL Protocol"=""',
            '',
            '[HKEY_CURRENT_USER\Software\Classes\smh-chrome\shell]',
            '',
            '[HKEY_CURRENT_USER\Software\Classes\smh-chrome\shell\open]',
            '',
            '[HKEY_CURRENT_USER\Software\Classes\smh-chrome\shell\open\command]',
            '@="powershell.exe -NoProfile -WindowStyle Hidden -Command \\"Start-Process chrome (\'%1\' -replace \'^smh-chrome:\', \'\')\\""',
            '',
        ]);

        return response($reg, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="smh-chrome.reg"',
        ]);
    }

    /**
     * @param  array{ok:bool,user:?User,hosxp_login:?string,opd_name:?string,reason:?string}  $result
     */
    private function handleAuthResult(Request $request, array $result, ?string $target = null): RedirectResponse
    {
        if ($result['ok'] && $result['user'] instanceof User) {
            Auth::login($result['user']);
            $request->session()->regenerate();

            return $this->redirectToTarget($result['user'], $request, $target);
        }

        $message = match ($result['reason']) {
            'no_online_session' => 'ไม่พบสถานะการเข้าสู่ระบบ HOSxP ของเครื่องนี้ กรุณาเข้าสู่ระบบด้วยตนเอง',
            'session_mismatch' => 'ข้อมูลผู้ใช้ HOSxP ไม่ตรงกับเครื่องที่ใช้งาน กรุณาเข้าสู่ระบบด้วยตนเอง',
            'user_not_matched_or_ambiguous' => 'ไม่พบชื่อ-นามสกุลที่ตรงกันในระบบ หรือมีชื่อซ้ำกัน กรุณาเข้าสู่ระบบด้วยตนเอง',
            default => 'ไม่สามารถเข้าสู่ระบบอัตโนมัติจาก HOSxP ได้ กรุณาเข้าสู่ระบบด้วยตนเอง',
        };

        return redirect()->away(PostLoginRedirect::toCurrent('login', $request))
            ->with('status', $message);
    }

    private function redirectToTarget(?User $user, Request $request, ?string $target = null): RedirectResponse
    {
        $defaultPath = PostLoginRedirect::defaultPath($user);

        // หากผู้ใช้ยังไม่ได้ตั้งรหัสผ่าน ให้บังคับไปหน้าตั้งรหัสผ่านก่อนเสมอ
        if ($defaultPath === 'settings/password') {
            return redirect()->away(PostLoginRedirect::toCurrent($defaultPath, $request));
        }

        $destination = $target ?? $defaultPath;

        return redirect()->away(PostLoginRedirect::toCurrent($destination, $request));
    }

    private function sanitizeTargetPath(mixed $rawTarget): ?string
    {
        if (! is_string($rawTarget)) {
            return null;
        }

        $path = trim($rawTarget);
        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        if (str_contains($path, '://')) {
            return null;
        }

        return ltrim($path, '/');
    }

    private function sanitizeVn(mixed $rawVn): ?string
    {
        if (! is_string($rawVn) && ! is_numeric($rawVn)) {
            return null;
        }

        $vn = trim((string) $rawVn);
        if ($vn === '' || ! preg_match('/^[0-9]{1,20}$/', $vn)) {
            return null;
        }

        return $vn;
    }
}
