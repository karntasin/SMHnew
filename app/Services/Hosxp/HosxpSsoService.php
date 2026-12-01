<?php

namespace App\Services\Hosxp;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Single Sign-On จาก HOSxP v3 (READ-ONLY 100%)
 * อ่านเฉพาะตาราง onlineuser และ opduser เพื่อเทียบชื่อ-นามสกุลกับตาราง users ใน app_db
 */
class HosxpSsoService
{
    /**
     * คำนำหน้าชื่อและยศที่อาจติดมาใน opduser.name (เรียงจากยาวไปสั้นเพื่อไม่ให้ตัดค้าง)
     *
     * @var list<string>
     */
    private const THAI_PREFIXES = [
        'ว่าที่ ร.ต.หญิง',
        'ว่าที่ ร.ท.หญิง',
        'ว่าที่ ร.อ.หญิง',
        'ว่าที่ พ.ต.หญิง',
        'ว่าที่ ร.ต.',
        'ว่าที่ ร.ท.',
        'ว่าที่ ร.อ.',
        'ว่าที่ พ.ต.',
        'พ.อ.(พิเศษ)',
        'พ.อ.พิเศษ',
        'พล.อ.หญิง',
        'พล.ท.หญิง',
        'พล.ต.หญิง',
        'พ.อ.หญิง',
        'พ.ท.หญิง',
        'พ.ต.หญิง',
        'ร.อ.หญิง',
        'ร.ท.หญิง',
        'ร.ต.หญิง',
        'จ.ส.อ.หญิง',
        'จ.ส.ท.หญิง',
        'จ.ส.ต.หญิง',
        'ส.อ.หญิง',
        'ส.ท.หญิง',
        'ส.ต.หญิง',
        'นางสาว',
        'พล.อ.',
        'พล.ท.',
        'พล.ต.',
        'พ.อ.',
        'พ.ท.',
        'พ.ต.',
        'ร.อ.',
        'ร.ท.',
        'ร.ต.',
        'จ.ส.อ.',
        'จ.ส.ท.',
        'จ.ส.ต.',
        'ส.อ.',
        'ส.ท.',
        'ส.ต.',
        'น.ส.',
        'ทพญ.',
        'ภญ.',
        'ทพ.',
        'ภก.',
        'นพ.',
        'พญ.',
        'ผศ.',
        'รศ.',
        'ดร.',
        'พลฯ',
        'ศ.',
        'นาง',
        'นาย',
        'คุณ',
        'หญิง',
    ];

    /**
     * ตรวจสอบและจับคู่ผู้ใช้งานจาก IP ของเครื่องที่เปิดเว็บ (แผน 1 & แผน 2)
     *
     * @return array{ok:bool,user:?User,hosxp_login:?string,opd_name:?string,reason:?string}
     */
    public function authenticateFromIp(string $ip, ?string $expectedHosxpUser = null): array
    {
        $ip = trim($ip);
        if ($ip === '') {
            return $this->fail('missing_ip');
        }

        $online = $this->resolveOnlineSessionByIp($ip);
        if ($online === null) {
            return $this->fail('no_online_session');
        }

        $loginname = $online['loginname'];
        $kskloginname = $online['kskloginname'];

        if ($expectedHosxpUser !== null && trim($expectedHosxpUser) !== '') {
            $expected = mb_strtolower(trim($expectedHosxpUser));
            $matchesLogin = $loginname !== '' && mb_strtolower($loginname) === $expected;
            $matchesKsk = $kskloginname !== '' && mb_strtolower($kskloginname) === $expected;
            if (! $matchesLogin && ! $matchesKsk) {
                return $this->fail('session_mismatch', $loginname);
            }
        }

        $opdUser = $this->resolveOpdUserFromOnlineSession($online);
        if ($opdUser === null || $opdUser['name'] === '') {
            $lookupLogin = $kskloginname !== '' ? $kskloginname : $loginname;

            return $this->fail('opduser_not_found', $lookupLogin);
        }

        $matchedUser = $this->findUniqueUserByFullName($opdUser['name']);
        if ($matchedUser === null) {
            return $this->fail('user_not_matched_or_ambiguous', $opdUser['loginname'], $opdUser['name']);
        }

        return [
            'ok' => true,
            'user' => $matchedUser,
            'hosxp_login' => $opdUser['loginname'],
            'opd_name' => $opdUser['name'],
            'reason' => null,
        ];
    }

    /**
     * ใน HOSxP v3 ฟิลด์ onlineuser.kskloginname มักเป็น loginname จริงใน opduser
     * ส่วน onlineuser.loginname มักเป็นชื่อผู้ใช้ Windows/MySQL จึงต้องตรวจ kskloginname ก่อนเสมอ
     *
     * @param  array{loginname:string,kskloginname:string,computername:string}  $online
     * @return array{loginname:string,name:string}|null
     */
    public function resolveOpdUserFromOnlineSession(array $online): ?array
    {
        foreach ([$online['kskloginname'] ?? '', $online['loginname'] ?? ''] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate === '') {
                continue;
            }

            $opdUser = $this->fetchOpdUser($candidate);
            if ($opdUser !== null && $opdUser['name'] !== '') {
                return $opdUser;
            }
        }

        return null;
    }

    /**
     * อ่าน session ล่าสุดของเครื่องจาก onlineuser (computername = IP)
     * รองรับการทดสอบบนเครื่อง Server เอง (127.0.0.1 / ::1) โดยเทียบกับ IP ของเครื่อง Server ด้วย
     *
     * @return array{loginname:string,kskloginname:string,computername:string}|null
     */
    public function resolveOnlineSessionByIp(string $ip): ?array
    {
        try {
            $candidateIps = [$ip];
            if (in_array($ip, ['127.0.0.1', '::1'], true)) {
                $candidateIps[] = '127.0.0.1';
                $candidateIps[] = '::1';
                $candidateIps[] = 'localhost';

                $hostIp = @gethostbyname((string) gethostname());
                if (is_string($hostIp) && filter_var($hostIp, FILTER_VALIDATE_IP)) {
                    $candidateIps[] = $hostIp;
                }

                $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
                if (is_string($appHost) && filter_var($appHost, FILTER_VALIDATE_IP)) {
                    $candidateIps[] = $appHost;
                }

                $candidateIps = array_values(array_unique($candidateIps));
            }

            $row = null;
            foreach ($this->hosxpReadConnections() as $connection) {
                try {
                    $row = DB::connection($connection)
                        ->table('onlineuser')
                        ->select('loginname', 'kskloginname', 'computername')
                        ->whereIn('computername', $candidateIps)
                        ->orderByDesc('ksklogintime')
                        ->first();
                    if ($row) {
                        break;
                    }
                } catch (Throwable) {
                    continue;
                }
            }

            if (! $row) {
                return null;
            }

            return [
                'loginname' => trim((string) HosxpVnScriptService::toUtf8((string) ($row->loginname ?? ''))),
                'kskloginname' => trim((string) HosxpVnScriptService::toUtf8((string) ($row->kskloginname ?? ''))),
                'computername' => trim((string) ($row->computername ?? '')),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * อ่านข้อมูลชื่อ-นามสกุลจาก opduser (Read-Only)
     *
     * @return array{loginname:string,name:string}|null
     */
    public function fetchOpdUser(string $loginname): ?array
    {
        foreach ($this->hosxpReadConnections() as $connection) {
            try {
                $row = DB::connection($connection)
                    ->table('opduser')
                    ->select('loginname', 'name')
                    ->where('loginname', $loginname)
                    ->first();

                if ($row) {
                    return [
                        'loginname' => trim((string) HosxpVnScriptService::toUtf8((string) ($row->loginname ?? ''))),
                        'name' => trim((string) HosxpVnScriptService::toUtf8((string) ($row->name ?? ''))),
                    ];
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function hosxpReadConnections(): array
    {
        $connections = ['hosxp'];
        if (is_array(config('database.connections.hosxp_backup'))) {
            $connections[] = 'hosxp_backup';
        }

        return $connections;
    }

    /**
     * อ่านค่า sys_var 'welcome_page' จาก HOSxP (Read-Only 100%)
     *
     * @return array{ok:bool,current_value:?string,matches_home:bool,matches_launcher:bool,error:?string}
     */
    public function getWelcomePageStatus(string $expectedHomeUrl, string $expectedLauncherUrl): array
    {
        try {
            $row = DB::connection('hosxp')
                ->table('sys_var')
                ->select('sys_value')
                ->where('sys_name', 'welcome_page')
                ->first();

            $value = $row ? trim((string) HosxpVnScriptService::toUtf8((string) ($row->sys_value ?? ''))) : null;
            if ($value === '') {
                $value = null;
            }

            return [
                'ok' => true,
                'current_value' => $value,
                'matches_home' => $value !== null && strcasecmp($value, $expectedHomeUrl) === 0,
                'matches_launcher' => $value !== null && strcasecmp($value, $expectedLauncherUrl) === 0,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'current_value' => null,
                'matches_home' => false,
                'matches_launcher' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * ตรวจสอบสถานะสคริปต์ปุ่ม CF (SYS_SCREEN_FORM, SYS_DOCTOR_FORM) ใน sys_app_script (Read-Only 100%)
     *
     * @return array{ok:bool,scripts:array<string,array{exists:bool,app_script_id:?int,allow_user_run:?string,update_date_time:?string,has_dfm:bool,script_length:int}>,error:?string}
     */
    public function getCfFormScriptsStatus(): array
    {
        $names = ['SYS_SCREEN_FORM', 'SYS_DOCTOR_FORM'];
        $emptyItem = [
            'exists' => false,
            'app_script_id' => null,
            'allow_user_run' => null,
            'update_date_time' => null,
            'has_dfm' => false,
            'script_length' => 0,
        ];

        $scripts = [
            'SYS_SCREEN_FORM' => $emptyItem,
            'SYS_DOCTOR_FORM' => $emptyItem,
        ];

        try {
            $rows = DB::connection('hosxp')
                ->table('sys_app_script')
                ->select('app_script_id', 'script_name', 'allow_user_run', 'update_date_time', 'script_text', 'script_dfm')
                ->whereIn('script_name', $names)
                ->get();

            foreach ($rows as $row) {
                $name = strtoupper(trim((string) ($row->script_name ?? '')));
                if (! array_key_exists($name, $scripts)) {
                    continue;
                }

                $scriptText = trim((string) ($row->script_text ?? ''));
                $scriptDfm = trim((string) ($row->script_dfm ?? ''));

                $scripts[$name] = [
                    'exists' => true,
                    'app_script_id' => $row->app_script_id !== null ? (int) $row->app_script_id : null,
                    'allow_user_run' => trim((string) ($row->allow_user_run ?? '')),
                    'update_date_time' => $row->update_date_time !== null ? (string) $row->update_date_time : null,
                    'has_dfm' => $scriptDfm !== '',
                    'script_length' => strlen($scriptText),
                ];
            }

            return [
                'ok' => true,
                'scripts' => $scripts,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'scripts' => $scripts,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * ตัดคำนำหน้าชื่อ/ยศทหาร และจัดช่องว่างให้เป็นมาตรฐานก่อนเทียบ
     */
    public function normalizeFullName(?string $rawName): string
    {
        $name = preg_replace('/\s+/u', ' ', trim((string) $rawName)) ?? '';
        if ($name === '') {
            return '';
        }

        // วนตัดคำนำหน้าซ้ำได้สูงสุด 3 รอบ เผื่อมีทั้งยศ + คำว่า "หญิง" หรือคำนำหน้าซ้อนกัน
        for ($i = 0; $i < 3; $i++) {
            $stripped = false;
            foreach (self::THAI_PREFIXES as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $name = ltrim(mb_substr($name, mb_strlen($prefix, 'UTF-8'), null, 'UTF-8'));
                    $stripped = true;
                    break;
                }
            }
            if (! $stripped) {
                break;
            }
        }

        return preg_replace('/\s+/u', ' ', trim($name)) ?? '';
    }

    /**
     * เทียบชื่อ-นามสกุลกับตาราง users ใน app_db (ต้องตรงเพียง 1 รายการเท่านั้น)
     */
    public function findUniqueUserByFullName(string $opdFullName): ?User
    {
        $normalizedTarget = $this->normalizeFullName($opdFullName);
        if ($normalizedTarget === '') {
            return null;
        }

        $parts = preg_split('/\s+/u', $normalizedTarget) ?: [];
        if (count($parts) < 2) {
            return null;
        }

        $lastName = $parts[count($parts) - 1];
        if (mb_strlen($lastName, 'UTF-8') < 2) {
            return null;
        }

        $candidates = User::query()
            ->where('name', 'like', '%'.$lastName.'%')
            ->get();

        $targetLower = mb_strtolower($normalizedTarget, 'UTF-8');
        $matches = $candidates->filter(function (User $user) use ($targetLower): bool {
            $candidateName = $this->normalizeFullName($user->name);

            return $candidateName !== '' && mb_strtolower($candidateName, 'UTF-8') === $targetLower;
        })->values();

        if ($matches->count() !== 1) {
            return null;
        }

        return $matches->first();
    }

    /**
     * @return array{ok:bool,user:?User,hosxp_login:?string,opd_name:?string,reason:?string}
     */
    private function fail(string $reason, ?string $hosxpLogin = null, ?string $opdName = null): array
    {
        return [
            'ok' => false,
            'user' => null,
            'hosxp_login' => $hosxpLogin,
            'opd_name' => $opdName,
            'reason' => $reason,
        ];
    }
}
