<?php

namespace App\Services\Finance;

use App\Models\Finance\CgdStmBatch;
use App\Models\Finance\StmImport;
use App\Support\Auth\Totp;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ดาวน์โหลดไฟล์ REP จากเว็บ e-Claim NHSO (OFC)
 * Flow: login → OTP (Google Authenticator) → เลือกเดือน → ดาวน์โหลด → นำเข้า
 *
 * หมายเหตุ: หน้าเว็บ NHSO เป็น Struts และอาจเปลี่ยน HTML ได้
 * ถ้า selector ไม่ตรง ระบบจะคืนข้อความ error ชัดเจนให้ปรับ config/path
 */
class CgdEclaimNhsoPortalService
{
    private string $scheme = 'cgd';

    public function forScheme(string $scheme): self
    {
        $clone = clone $this;
        $clone->scheme = $scheme;

        return $clone;
    }

    public function isConfigured(?string $overrideUsername = null, ?string $overridePassword = null): bool
    {
        $u = filled($overrideUsername) ? $overrideUsername : config('cgd_eclaim.username');
        $p = filled($overridePassword) ? $overridePassword : config('cgd_eclaim.password');

        return filled($u) && filled($p);
    }

    public function configuredTotpSecret(?string $overrideSecret = null): ?string
    {
        if (filled($overrideSecret)) {
            return trim($overrideSecret);
        }

        $schemeSecret = config("claim_schemes.{$this->scheme}.totp_secret");
        if (filled($schemeSecret)) {
            return trim($schemeSecret);
        }

        $globalSecret = config('cgd_eclaim.totp_secret');
        if (filled($globalSecret)) {
            return trim($globalSecret);
        }

        return null;
    }

    public function isTotpConfigured(?string $overrideSecret = null): bool
    {
        return filled($this->configuredTotpSecret($overrideSecret));
    }

    public function isAuthenticated(): bool
    {
        try {
            $state = $this->loadSession();
            return ($state['phase'] ?? '') === 'authenticated' && ! empty($state['cookies']);
        } catch (\Throwable) {
            return false;
        }
    }



    private function maininscl(): string
    {
        return \App\Support\Finance\ClaimScheme::exists($this->scheme)
            ? \App\Support\Finance\ClaimScheme::maininscl($this->scheme)
            : 'ofc';
    }

    /**
     * @return array{status:string,message:string,session?:array<string,mixed>}
     */
    public function startLogin(
        int $year,
        int $month,
        ?string $overrideUsername = null,
        ?string $overridePassword = null,
        ?string $overrideTotpSecret = null,
        bool $autoSubmitOtp = true,
    ): array
    {
        $this->assertConfigured($overrideUsername, $overridePassword);
        $this->assertPeriod($year, $month);

        $jar = new CookieJar();
        $client = $this->client($jar);

        // e-Claim ปัจจุบันบังคับ SSO → NHSO IAM (Keycloak)
        $ssoUrl = $this->url((string) config('cgd_eclaim.login_path'));
        $loginPage = $this->request($client, 'GET', $ssoUrl);
        $form = $this->extractFormById($loginPage['body'], 'kc-form-login', $loginPage['url'])
            ?? $this->extractLoginForm($loginPage['body'], $loginPage['url']);

        if ($form === null) {
            throw new RuntimeException(
                'ไม่พบฟอร์มเข้าสู่ระบบ NHSO IAM — ตรวจเครือข่ายถึง eclaim.nhso.go.th / iam.nhso.go.th หรือ CGD_ECLAIM_LOGIN_PATH'
            );
        }

        $payload = $form['fields'];
        $userKey = $this->guessField($payload, ['username', 'user', 'userid', 'login', 'userName', 'usr']);
        $passKey = $this->guessField($payload, ['password', 'pass', 'pwd', 'userPassword']);
        if (! $userKey || ! $passKey) {
            throw new RuntimeException('ไม่พบช่อง username/password ในหน้า NHSO IAM');
        }

        $username = filled($overrideUsername) ? trim($overrideUsername) : (string) config('cgd_eclaim.username');
        $password = filled($overridePassword) ? (string) $overridePassword : (string) config('cgd_eclaim.password');

        $payload[$userKey] = $username;
        $payload[$passKey] = $password;
        $payload['login'] = $payload['login'] ?? 'เข้าสู่ระบบ';
        $payload['credentialId'] = $payload['credentialId'] ?? '';

        $postUrl = $form['action'] ?: $loginPage['url'];
        $loginRes = $this->request($client, 'POST', $postUrl, [
            'form_params' => $payload,
            'headers' => ['Referer' => $loginPage['url']],
        ]);

        $effectiveSecret = $this->configuredTotpSecret($overrideTotpSecret);

        $state = [
            'year' => $year,
            'month' => $month,
            'cookies' => $this->exportCookies($jar),
            'started_at' => now()->toIso8601String(),
            'last_url' => $loginRes['url'],
        ];
        if (filled($effectiveSecret)) {
            $state['totp_secret'] = $effectiveSecret;
        }

        // เริ่ม login ใหม่ = เคลียร์คิวดาวน์โหลดชุดเก่า
        unset($state['pending_excel_links'], $state['download_dir'], $state['download_done'], $state['download_total']);

        $res = $this->resolveAuthStep($client, $jar, $state, $loginRes);

        // Auto-submit OTP ทันทีหากระบบมี TOTP Secret Key อยู่แล้ว (Zero-click authentication)
        if ($autoSubmitOtp && ($res['status'] ?? '') === 'awaiting_otp' && filled($effectiveSecret)) {
            $otp = Totp::generate($effectiveSecret);
            if (strlen($otp) === 6) {
                try {
                    $otpRes = $this->submitOtp($otp);
                    $otpRes['message'] = 'เข้าสู่ระบบสำเร็จ (ยืนยัน OTP อัตโนมัติด้วย Secret Key เรียบร้อยแล้ว)';

                    return $otpRes;
                } catch (\Throwable $autoOtpErr) {
                    Log::warning("NHSO Auto-OTP submission failed, attempting retry on fresh time window: {$autoOtpErr->getMessage()}");

                    // หากชนรอบ TOTP เดิมหรือถูกปฏิเสธ ให้รอให้เข้าสู่รอบวินาทีใหม่แล้วลองอีกครั้ง
                    $remain = Totp::timeRemaining();
                    if ($remain <= 8 || str_contains($autoOtpErr->getMessage(), 'ไม่ถูกต้อง')) {
                        $sleepSeconds = max(1, min(6, $remain + 1));
                        sleep($sleepSeconds);
                        $freshOtp = Totp::generate($effectiveSecret);
                        if (strlen($freshOtp) === 6) {
                            try {
                                $otpRes = $this->submitOtp($freshOtp);
                                $otpRes['message'] = 'เข้าสู่ระบบสำเร็จ (ยืนยัน OTP อัตโนมัติด้วย Secret Key เรียบร้อยแล้ว - Retry)';

                                return $otpRes;
                            } catch (\Throwable $retryErr) {
                                Log::warning("NHSO Auto-OTP retry failed, falling back to manual entry: {$retryErr->getMessage()}");
                            }
                        }
                    }
                }
            }
        }

        return $res;
    }

    /**
     * @return array{status:string,message:string,session?:array<string,mixed>}
     */
    public function submitOtp(string $otp, ?string $deviceLabel = null): array
    {
        $otp = trim($otp);
        if (! preg_match('/^\d{6}$/', $otp)) {
            throw new RuntimeException('รหัส Authenticator ต้องเป็นตัวเลข 6 หลัก');
        }

        $state = $this->loadSession();
        $phase = $state['phase'] ?? null;
        if (! in_array($phase, ['awaiting_otp', 'configure_totp'], true)) {
            throw new RuntimeException('ยังไม่ได้เริ่ม login หรือ session หมดอายุ — กดเริ่มเข้าสู่ระบบใหม่');
        }

        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);

        $fields = $state['otp_fields'] ?? [];
        if ($phase === 'configure_totp') {
            $fields['totp'] = $otp;
            if (! isset($fields['totpSecret']) && ! empty($state['totp_secret'])) {
                $fields['totpSecret'] = (string) $state['totp_secret'];
            }
            $fields['userLabel'] = $deviceLabel ?: ($fields['userLabel'] ?: 'Hospital App');
            if (! isset($fields['logout-sessions'])) {
                $fields['logout-sessions'] = 'on';
            }
        } else {
            $otpKey = $this->guessField($fields, [
                'otp', 'totp', 'token', 'gcode', 'google', 'authcode', 'authCode',
                'oneTimePassword', 'securityCode', 'code', 'pin',
            ]) ?: $this->firstEmptyTextField($fields);

            if (! $otpKey) {
                $fields['otp'] = $otp;
            } else {
                $fields[$otpKey] = $otp;
            }
            $fields['login'] = $fields['login'] ?? 'เข้าสู่ระบบ';
        }

        $action = (string) ($state['otp_action'] ?? $state['last_url'] ?? '');
        if ($action === '') {
            throw new RuntimeException('ไม่พบ URL สำหรับส่ง OTP — เริ่มเข้าสู่ระบบใหม่');
        }

        $res = $this->request($client, 'POST', $action, [
            'form_params' => $fields,
            'headers' => ['Referer' => $action],
        ]);

        $state['cookies'] = $this->exportCookies($jar);
        $state['last_url'] = $res['url'];

        try {
            return $this->resolveAuthStep($client, $jar, $state, $res, true);
        } catch (RuntimeException $e) {
            if ($this->looksLikeConfigureTotp($res['body'], $res['url']) || $this->looksLikeOtpChallenge($res['body'], $res['url'])) {
                $this->captureOtpFormState($state, $res);
                $this->storeSession($state);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string,mixed>  $state
     * @param  array{body:string,url:string,status:int}  $res
     * @return array{status:string,message:string,session?:array<string,mixed>}
     */
    private function resolveAuthStep(Client $client, CookieJar $jar, array $state, array $res, bool $fromOtpSubmit = false): array
    {
        $state['cookies'] = $this->exportCookies($jar);
        $state['last_url'] = $res['url'];

        if ($this->looksLikeConfigureTotp($res['body'], $res['url'])) {
            $this->captureOtpFormState($state, $res);
            $state['phase'] = 'configure_totp';
            $this->storeSession($state);

            if ($fromOtpSubmit) {
                throw new RuntimeException(
                    $this->extractErrorHint($res['body'])
                        ?: 'รหัส Authenticator ไม่ถูกต้องหรือยังไม่ได้เพิ่มรหัสลับในแอป — ลองใหม่'
                );
            }

            return [
                'status' => 'configure_totp',
                'message' => 'บัญชี SSO ต้องตั้งค่า Google Authenticator ครั้งแรก — เพิ่มรหัสลับในแอป แล้วกรอก OTP 6 หลัก',
                'session' => $this->publicSession($state),
            ];
        }

        if ($this->looksLikeOtpChallenge($res['body'], $res['url'])) {
            $this->captureOtpFormState($state, $res);
            $state['phase'] = 'awaiting_otp';
            if (empty($state['totp_secret'])) {
                $configured = $this->configuredTotpSecret();
                if ($configured) {
                    $state['totp_secret'] = $configured;
                }
            }
            $this->storeSession($state);

            if ($fromOtpSubmit) {
                throw new RuntimeException(
                    $this->extractErrorHint($res['body'])
                        ?: 'รหัส Authenticator ไม่ถูกต้องหรือหมดอายุ — ลองรหัสชุดใหม่'
                );
            }

            return [
                'status' => 'awaiting_otp',
                'message' => 'ระบบถามรหัส Google Authenticator — กรอกรหัส 6 หลักแล้วกดยืนยัน',
                'session' => $this->publicSession($state),
            ];
        }

        if ($this->looksLoggedIn($res['body'], $res['url']) || $this->canOpenValidation($client)) {
            // ยืนยันอีกครั้งว่าเข้าหน้า Validation OFC ได้จริงหลัง login
            $year = isset($state['year']) ? (int) $state['year'] : null;
            $month = isset($state['month']) ? (int) $state['month'] : null;
            $validationPage = null;

            try {
                $validationPage = $this->openValidationOfcPage($client, $year, $month);
                $state['validation_url'] = $validationPage['url'];
                $state['cookies'] = $this->exportCookies($jar);
            } catch (RuntimeException $e) {
                Log::warning('Login e-Claim SSO ผ่านแล้ว แต่เปิดหน้า Validation OFC ไม่ได้: '.$e->getMessage());
                $state['validation_error'] = $e->getMessage();
            }

            $state['phase'] = 'authenticated';
            unset($state['otp_action'], $state['otp_fields'], $state['totp_secret']);

            // Auto-scan ไฟล์ของเดือนเป้าหมายเพื่อเช็คไฟล์ที่เคยดาวน์โหลดแล้ว
            if ($validationPage && ! empty($validationPage['body'])) {
                try {
                    $allLinks = $this->extractExcelExportLinks($validationPage['body'], $validationPage['url']);
                [$allowedLinks, $skippedWrongName] = $this->partitionAllowedRepLinks($allLinks);
                $lookup = $this->loadExistingBatchLookup();
                $files = [];
                $existingCount = 0;
                $newCount = 0;

                foreach ($allowedLinks as $link) {
                    $fname = $link['filename'];
                    $existing = $this->matchExistingBatch($fname, $lookup);
                    $isExisting = $existing !== null;

                    if ($isExisting) {
                        $existingCount++;
                    } else {
                        $newCount++;
                    }

                    $files[] = [
                        'filename' => $fname,
                        'base_name' => pathinfo($fname, PATHINFO_FILENAME),
                        'url' => $link['url'],
                        'already_downloaded' => $isExisting,
                        'batch' => $existing ? [
                            'id' => (int) $existing->id,
                            'document_no' => $existing->document_no,
                            'row_count' => (int) $existing->row_count,
                            'total_approved' => (float) $existing->total_approved,
                            'created_at' => optional($existing->created_at)->toIso8601String() ?? '',
                        ] : null,
                    ];
                }

                $state['scanned_summary'] = [
                    'total_files' => count($allLinks),
                    'allowed_files' => count($allowedLinks),
                    'new_files' => $newCount,
                    'existing_files' => $existingCount,
                    'skipped_wrong_name' => $skippedWrongName,
                    'files' => $files,
                    'scanned_at' => now()->toIso8601String(),
                ];
            } catch (\Throwable $scanErr) {
                Log::warning('CGD NHSO auto-scan after login failed: '.$scanErr->getMessage());
            }
            }

            $this->storeSession($state);

            $scanInfo = '';
            if (isset($state['scanned_summary'])) {
                $s = $state['scanned_summary'];
                $scanInfo = " · พบ {$s['allowed_files']} ไฟล์ (ใหม่ {$s['new_files']}, เคยโหลดแล้ว {$s['existing_files']})";
            }

            return [
                'status' => 'authenticated',
                'message' => 'เข้าสู่ระบบสำเร็จ และเปิดหน้า Validation OFC ได้แล้ว'.$scanInfo.' — ตรวจสอบและกดดาวน์โหลดได้',
                'session' => $this->publicSession($state),
            ];
        }

        $hint = $this->extractErrorHint($res['body']);
        if ($hint && (str_contains($hint, 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง') || str_contains(strtolower($hint), 'invalid user'))) {
            throw new RuntimeException(
                'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง (รหัสผ่านเดิมอาจหมดอายุตามรอบ 90 วันของ สปสช. หรือมีการเปลี่ยนรหัสผ่านบนเว็บ e-Claim) — โปรดระบุรหัสผ่านใหม่ในช่องด้านล่างแล้วลองอีกครั้ง'
            );
        }

        if ($hint && (str_contains($hint, 'หมดเวลา') || str_contains(strtolower($hint), 'expired') || str_contains($hint, 'เริ่มต้นใหม่'))) {
            $this->clearSession();
            throw new RuntimeException(
                'เซสชันการเข้าสู่ระบบ NHSO IAM หมดเวลาแล้ว (Server Timeout) — ระบบได้รีเซ็ตสถานะเรียบร้อยแล้ว กรุณากดปุ่ม "1) เริ่มเข้าสู่ระบบ" ใหม่อีกครั้งเพื่อรับ QR Code ชุดใหม่'
            );
        }

        $hint = $hint ?: 'เข้าสู่ระบบไม่สำเร็จ — ตรวจ username/password หรือ OTP';
        throw new RuntimeException($hint);
    }

    /**
     * @param  array<string,mixed>  $state
     * @param  array{body:string,url:string,status:int}  $res
     */
    private function captureOtpFormState(array &$state, array $res): void
    {
        $form = $this->extractFormById($res['body'], 'kc-totp-settings-form', $res['url'])
            ?? $this->extractFormById($res['body'], 'kc-otp-login-form', $res['url'])
            ?? $this->extractForm($res['body'], $res['url']);

        $state['otp_action'] = $form['action'] ?? $res['url'];
        $state['otp_fields'] = $form['fields'] ?? [];
        if (! empty($state['otp_fields']['totpSecret'])) {
            $state['totp_secret'] = $state['otp_fields']['totpSecret'];
        } elseif ($secret = $this->extractTotpSecretFromHtml($res['body'])) {
            $state['totp_secret'] = $secret;
            $state['otp_fields']['totpSecret'] = $secret;
        }

        if (preg_match('/<img\b[^>]*\bid=["\']kc-totp-secret-qr-code["\'][^>]*\bsrc=["\']([^"\']+)["\']/i', $res['body'], $qrM)
            || preg_match('/<img\b[^>]*\bsrc=["\'](data:image\/[^"\']+)["\']/i', $res['body'], $qrM)) {
            $state['totp_qr'] = html_entity_decode($qrM[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    /**
     * @return array{
     *   downloaded:list<array{filename:string,path:string}>,
     *   imported:list<array{filename:string,document_no:?string,updated:bool,batch_id:int}>,
     *   failures:list<string>,
     *   pending:int,
     *   skipped_existing:int,
     *   skipped_name:int,
     *   message:string
     * }
     */
    public function downloadAndImport(
        CgdStmImportService $importer,
        ?string $notes = null,
        int $batchSize = 5,
        bool $skipExisting = true,
    ): array {
        // batchSize = 0 หมายถึงดาวน์โหลดทุกไฟล์ที่เหลือในครั้งเดียว
        $downloadAll = $batchSize <= 0;
        $timeLimit = $downloadAll ? 1800 : 600;
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeLimit);
        }
        @ini_set('max_execution_time', (string) $timeLimit);
        @ini_set('memory_limit', '1024M');
        if (! $downloadAll) {
            $batchSize = max(1, min(50, $batchSize));
        }

        $state = $this->loadSession();
        if (($state['phase'] ?? null) !== 'authenticated') {
            throw new RuntimeException('ยังไม่ได้ login สำเร็จ — เริ่มเข้าสู่ระบบและกรอก OTP ก่อน');
        }

        $year = (int) $state['year'];
        $month = (int) $state['month'];
        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);

        $pending = $state['pending_excel_links'] ?? null;
        $baseUrl = (string) ($state['validation_url'] ?? $this->validationUrl());
        $dir = (string) ($state['download_dir'] ?? '');
        $skippedWrongName = (int) ($state['download_skipped_name'] ?? 0);
        $skippedExistingCount = (int) ($state['download_skipped_existing'] ?? 0);

        // ถ้ายังไม่มีคิวไฟล์ — เปิดหน้า Validation แล้วเก็บเฉพาะลิงก์ Excel File
        if (! is_array($pending) || $pending === []) {
            $page = $this->openValidationOfcPage($client, $year, $month);
            $html = $page['body'];
            $baseUrl = $page['url'];

            $this->storeDebugHtml('validation_after_show_'.sprintf('%04d%02d', $year, $month), $html);
            $this->storeDebugMeta('validation_after_show_'.sprintf('%04d%02d', $year, $month), [
                'url' => $baseUrl,
                'year' => $year,
                'month' => $month,
                'excel_links' => $this->extractExcelExportLinks($html, $baseUrl),
            ]);

            $allLinks = $this->extractExcelExportLinks($html, $baseUrl);
            [$allowedLinks, $skippedNow] = $this->partitionAllowedRepLinks($allLinks);
            $skippedWrongName = $skippedNow;

            $lookup = $this->loadExistingBatchLookup();
            $pending = [];
            $skippedExistingInInit = 0;

            foreach ($allowedLinks as $link) {
                $fname = $link['filename'];
                $existing = $this->matchExistingBatch($fname, $lookup);
                if ($skipExisting && $existing !== null) {
                    $skippedExistingInInit++;
                    continue;
                }
                $pending[] = $link;
            }

            $skippedExistingCount += $skippedExistingInInit;

            if ($pending === []) {
                if ($skippedExistingInInit > 0) {
                    $msg = "ไฟล์ทั้งหมด {$skippedExistingInInit} รายการในเดือนนี้ เคยดาวน์โหลดและนำเข้าสู่ระบบแล้ว (ข้ามการดาวน์โหลดทั้งหมด) · หากต้องการนำเข้าใหม่ ให้เอาเครื่องหมายถูกออกจาก 'ข้ามไฟล์ที่เคยดาวน์โหลดแล้ว'";

                    return [
                        'downloaded' => [],
                        'imported' => [],
                        'failures' => [],
                        'pending' => 0,
                        'skipped_existing' => $skippedExistingCount,
                        'skipped_name' => $skippedWrongName,
                        'message' => $msg,
                    ];
                }
                if ($allLinks !== []) {
                    throw new RuntimeException(
                        'พบไฟล์ Excel '.$skippedWrongName.' รายการ แต่ไม่มีชื่อขึ้นต้นด้วย '
                        .CgdClaimFilenameGuard::repPrefixHint($this->scheme).' — ข้ามทั้งหมด'
                    );
                }
                if ($this->validationResultTableEmpty($html)) {
                    throw new RuntimeException(
                        'แสดงข้อมูลเดือน '.sprintf('%02d/%d', $month, $year)
                        .' สำเร็จ แต่ยังไม่มีรายการในตาราง (เดือนนี้อาจยังไม่มีไฟล์บน e-Claim)'
                    );
                }
                throw new RuntimeException(
                    'พบตารางผลลัพธ์แล้ว แต่ไม่พบลิงก์คอลัมน์ Excel File (InvoiceReportExcelAction) — ดู debug ที่ storage/app/private/finance/cgd-stm/debug/'
                );
            }

            $storageBase = \App\Support\Finance\ClaimScheme::storageDir($this->scheme);
            $dir = $storageBase.'/nhso/'.$year.sprintf('%02d', $month).'/'.now()->format('Ymd_His');
            Storage::disk('local')->makeDirectory($dir);
            $state['download_dir'] = $dir;
            $state['pending_excel_links'] = $pending;
            $state['download_total'] = count($pending);
            $state['download_done'] = 0;
            $state['download_skipped_name'] = $skippedWrongName;
            $state['download_skipped_existing'] = $skippedExistingCount;
        } else {
            // กรองซ้ำกรณีคิวเก่าที่ยังไม่ได้เช็คชื่อไฟล์ หรือเช็คไฟล์ซ้ำ
            [$pending, $extraSkipped] = $this->partitionAllowedRepLinks($pending);
            $skippedWrongName += $extraSkipped;
            $state['download_skipped_name'] = $skippedWrongName;

            if ($skipExisting) {
                $lookup = $this->loadExistingBatchLookup();
                $stillPending = [];
                $alreadyCount = 0;
                foreach ($pending as $link) {
                    if ($this->matchExistingBatch($link['filename'], $lookup) !== null) {
                        $alreadyCount++;
                    } else {
                        $stillPending[] = $link;
                    }
                }
                $pending = $stillPending;
                $skippedExistingCount += $alreadyCount;
                $state['download_skipped_existing'] = $skippedExistingCount;
                if ($alreadyCount > 0) {
                    $state['pending_excel_links'] = $pending;
                    $state['download_total'] = max(0, (int) ($state['download_total'] ?? 0) - $alreadyCount);
                }
            }
        }

        if ($dir === '') {
            $storageBase = \App\Support\Finance\ClaimScheme::storageDir($this->scheme);
            $dir = $storageBase.'/nhso/'.$year.sprintf('%02d', $month).'/'.now()->format('Ymd_His');
            Storage::disk('local')->makeDirectory($dir);
            $state['download_dir'] = $dir;
        }

        $take = $downloadAll ? count($pending) : $batchSize;
        $chunk = array_splice($pending, 0, $take);
        $downloaded = [];
        $imported = [];
        $failures = [];
        $lookupForChunk = $this->loadExistingBatchLookup();

        foreach ($chunk as $link) {
            $filename = $link['filename'];

            // ข้ามดาวน์โหลดถ้าชื่อไม่ตรง prefix (กันคิวเก่า / ชื่อเปลี่ยนตอนดาวน์โหลด)
            if (! CgdClaimFilenameGuard::isAllowedRep($filename, $this->scheme)) {
                $skippedWrongName++;
                continue;
            }

            // ข้ามดาวน์โหลดถ้าเคยนำเข้าแล้ว
            if ($skipExisting && $this->matchExistingBatch($filename, $lookupForChunk) !== null) {
                $skippedExistingCount++;
                continue;
            }

            try {
                $bin = $this->request($client, 'GET', $link['url'], [
                    'raw' => true,
                    'headers' => ['Referer' => $baseUrl],
                ]);
                $body = $bin['body'];
                if ($body === '' || ! $this->looksLikeSpreadsheetBinary($body)) {
                    throw new RuntimeException('ได้หน้าเว็บแทนไฟล์ Excel — ข้ามรายการนี้');
                }

                // บังคับนามสกุล .xls ถ้าเป็น OLE จริง
                if (! preg_match('/\.(xls|xlsx|csv)$/i', $filename)) {
                    $filename = preg_replace('/\.ecd$/i', '', $filename).'.xls';
                }

                if (! CgdClaimFilenameGuard::isAllowedRep($filename, $this->scheme)) {
                    $skippedWrongName++;
                    continue;
                }

                $storedRel = $dir.'/'.$filename;
                Storage::disk('local')->put($storedRel, $body);
                $absolute = Storage::disk('local')->path($storedRel);
                $downloaded[] = ['filename' => $filename, 'path' => $storedRel];

                $result = $importer->importFromAbsolutePath(
                    $absolute,
                    $filename,
                    $storedRel,
                    $notes ?: 'ดาวน์โหลดจาก e-Claim NHSO '.strtoupper($this->maininscl()).' '.sprintf('%02d/%d', $month, $year),
                    $this->scheme,
                );

                $imported[] = [
                    'filename' => $filename,
                    'document_no' => $result['batch']->document_no,
                    'updated' => (bool) $result['updated'],
                    'batch_id' => (int) $result['batch']->id,
                ];
            } catch (\Throwable $e) {
                $failures[] = $filename.' — '.$e->getMessage();
                Log::warning('CGD NHSO download/import failed', [
                    'file' => $filename,
                    'url' => $link['url'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $state['cookies'] = $this->exportCookies($jar);
        $state['phase'] = 'authenticated';
        $state['validation_url'] = $baseUrl;
        $state['pending_excel_links'] = array_values($pending);
        $state['download_done'] = (int) ($state['download_done'] ?? 0) + count($chunk);
        $state['download_skipped_name'] = $skippedWrongName;
        $state['download_skipped_existing'] = $skippedExistingCount;
        $total = (int) ($state['download_total'] ?? ($state['download_done'] + count($pending)));
        $state['download_total'] = $total;

        // อัปเดต scanned_summary ให้รายการไฟล์ที่เพิ่งดาวน์โหลดมีสถานะ already_downloaded = true
        if (isset($state['scanned_summary']['files']) && is_array($state['scanned_summary']['files'])) {
            $importedNames = collect($imported)->pluck('filename')->map(fn ($n) => $this->normalizeReportToken($n))->all();
            foreach ($state['scanned_summary']['files'] as &$scFile) {
                if (in_array($this->normalizeReportToken($scFile['filename']), $importedNames, true)) {
                    $scFile['already_downloaded'] = true;
                }
            }
            unset($scFile);
            $state['scanned_summary']['existing_files'] = collect($state['scanned_summary']['files'])->where('already_downloaded', true)->count();
            $state['scanned_summary']['new_files'] = count($state['scanned_summary']['files']) - $state['scanned_summary']['existing_files'];
        }

        $this->storeSession($state);

        $remaining = count($pending);
        $msg = 'นำเข้า Excel จากคอลัมน์ Excel File · ชุดนี้ '.count($imported).'/'.count($chunk).' ไฟล์';
        $msg .= ' · รวมแล้ว '.$state['download_done'].'/'.$total;
        if ($skippedExistingCount > 0) {
            $msg .= ' · ข้ามไฟล์ที่เคยนำเข้าแล้ว '.$skippedExistingCount.' ไฟล์';
        }
        if ($skippedWrongName > 0) {
            $msg .= ' · ข้ามชื่อไม่ตรง '.CgdClaimFilenameGuard::repPrefixHint($this->scheme).' '.$skippedWrongName.' ไฟล์';
        }
        if ($remaining > 0) {
            $msg .= " · เหลือ {$remaining} ไฟล์ กดดาวน์โหลดอีกครั้งเพื่อทำต่อ";
        } else {
            $msg .= ' · ครบทุกไฟล์แล้ว';
            unset($state['pending_excel_links'], $state['download_dir'], $state['download_skipped_name'], $state['download_skipped_existing']);
            $this->storeSession($state);
        }
        if ($failures !== []) {
            $msg .= ' · ไม่สำเร็จ '.count($failures).' ไฟล์';
        }

        return [
            'downloaded' => $downloaded,
            'imported' => $imported,
            'failures' => $failures,
            'pending' => $remaining,
            'skipped_existing' => $skippedExistingCount,
            'skipped_name' => $skippedWrongName,
            'message' => $msg,
        ];
    }

    /**
     * ดาวน์โหลดและนำเข้าไฟล์เดี่ยวจาก URL ลิงก์ตรงของ e-Claim (ใช้สำหรับระบบทยอยดาวน์โหลด 6 เดือนย้อนหลัง)
     *
     * @param array{url: string, filename: string} $link
     */
    public function downloadSingleFile(
        array $link,
        CgdStmImportService $importer,
        ?string $notes = null
    ): array {
        $state = $this->loadSession();
        if (($state['phase'] ?? null) !== 'authenticated') {
            throw new \RuntimeException('ยังไม่ได้ login สำเร็จ — เริ่มเข้าสู่ระบบและกรอก OTP ก่อน');
        }

        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);
        $baseUrl = (string) ($state['validation_url'] ?? $this->validationUrl());
        $filename = $link['filename'];

        if (! CgdClaimFilenameGuard::isAllowedRep($filename, $this->scheme)) {
            throw new \RuntimeException("ชื่อไฟล์ {$filename} ไม่ตรงตามรูปแบบที่กำหนด");
        }

        $storageBase = \App\Support\Finance\ClaimScheme::storageDir($this->scheme);
        $dir = $storageBase.'/nhso/historical/'.now()->format('Ym');
        \Illuminate\Support\Facades\Storage::disk('local')->makeDirectory($dir);

        $bin = $this->request($client, 'GET', $link['url'], [
            'raw' => true,
            'headers' => ['Referer' => $baseUrl],
        ]);
        $body = $bin['body'];
        if ($body === '' || ! $this->looksLikeSpreadsheetBinary($body)) {
            throw new \RuntimeException("ดาวน์โหลด {$filename} ล้มเหลว (ได้หน้าเว็บแทนไฟล์ Excel)");
        }

        if (! preg_match('/\.(xls|xlsx|csv)$/i', $filename)) {
            $filename = preg_replace('/\.ecd$/i', '', $filename).'.xls';
        }

        $storedRel = $dir.'/'.$filename;
        \Illuminate\Support\Facades\Storage::disk('local')->put($storedRel, $body);
        $absolute = \Illuminate\Support\Facades\Storage::disk('local')->path($storedRel);

        $result = $importer->importFromAbsolutePath(
            $absolute,
            $filename,
            $storedRel,
            $notes ?: 'RCM Historical Sync 6 Months',
            $this->scheme
        );

        $state['cookies'] = $this->exportCookies($jar);
        $this->storeSession($state);

        return [
            'filename' => $filename,
            'document_no' => $result['batch']->document_no,
            'updated' => (bool) $result['updated'],
            'batch_id' => (int) $result['batch']->id,
            'row_count' => (int) $result['batch']->row_count,
            'total_approved' => (float) $result['batch']->total_approved,
        ];
    }

    public function statementUrl(): string
    {
        if (\App\Support\Finance\ClaimScheme::exists($this->scheme)) {
            return $this->url(\App\Support\Finance\ClaimScheme::statementPath($this->scheme));
        }

        return $this->url('/webComponent/nch/StatementReportWebAction.do');
    }

    public function statementListUrl(): string
    {
        if ($this->scheme === 'ucs') {
            return $this->url('/webComponent/ucs/statementUCSViewAction.do');
        }

        return $this->url('/webComponent/nch/StatementReportWebActionList.do');
    }

    public function statementDownloadUrl(): string
    {
        if ($this->scheme === 'ucs') {
            return $this->url('/webComponent/ucs/statementUCSDownloadAction.do');
        }

        return $this->url('/webComponent/nch/RepStatementOFCReportExcelWebAction.do');
    }

    /**
     * สแกนรายการไฟล์ Statement (STM) จากหน้า Statement Report (/webComponent/nch/StatementReportWebAction.do)
     *
     * @param  list<string>  $serviceTypes  (OP, IP)
     * @return array{
     *   total_files: int,
     *   new_files: int,
     *   existing_files: int,
     *   files: list<array{
     *     hcode: string,
     *     maininscl: string,
     *     person_type: string,
     *     gyear: string,
     *     gmonth: string,
     *     revision: string,
     *     documentno: string,
     *     filename: string,
     *     claim_submission_no: string,
     *     already_imported: bool
     *   }>
     * }
     */
    public function scanStmFiles(?int $year = null, ?int $month = null, array $serviceTypes = ['OP', 'IP']): array
    {
        $state = $this->loadSession();
        if (($state['phase'] ?? null) !== 'authenticated') {
            throw new RuntimeException('ยังไม่ได้ login สำเร็จ — เริ่มเข้าสู่ระบบและกรอก OTP ก่อน');
        }

        $year = $year ?: (int) ($state['year'] ?? now()->year);
        $month = $month ?: (int) ($state['month'] ?? now()->month);
        $buddhistYear = $year < 2400 ? ($year + 543) : $year;

        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);

        $stmFiles = [];
        $maininscl = strtoupper($this->maininscl() === 'lgo' ? 'LGO' : ($this->maininscl() === 'ucs' ? 'UCS' : 'OFC'));
        $hcode = (string) config('cgd_eclaim.hcode', '14689');

        if ($this->scheme === 'ucs') {
            $ceYear = $buddhistYear > 2400 ? ($buddhistYear - 543) : $buddhistYear;
            try {
                $res = $this->request($client, 'POST', $this->statementListUrl(), [
                    'form_params' => [
                        'year' => (string) $ceYear,
                        'month' => sprintf('%02d', $month),
                        'hcode' => $hcode,
                        'person_type' => '',
                        'period_no' => '',
                    ],
                    'headers' => [
                        'Referer' => $this->statementUrl(),
                    ],
                ]);

                $html = $res['body'];
                if (preg_match_all(
                    "/downloadBill\(\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']+)'\s*,\s*'([^']*)'\s*,\s*'([^']*)'\s*\)/",
                    $html,
                    $matches,
                    PREG_SET_ORDER
                )) {
                    foreach ($matches as $m) {
                        $docNo = $m[1];
                        $personTypeNum = $m[2];
                        $itemHcode = $m[3] ?: $hcode;
                        $hname = $m[4];
                        $provinceName = $m[5];
                        $dateFrom = $m[6];
                        $dateTo = $m[7];

                        $personType = ($personTypeNum === '2') ? 'IP' : 'OP';
                        $filename = "{$docNo}.xls";
                        $submissionNo = $docNo;

                        $alreadyImported = StmImport::query()
                            ->where('claim_submission_no', $submissionNo)
                            ->orWhere('filename', $filename)
                            ->exists();

                        $stmFiles[$submissionNo] = [
                            'hcode' => $itemHcode,
                            'maininscl' => 'UCS',
                            'person_type' => $personType,
                            'person_type_num' => $personTypeNum,
                            'gyear' => (string) $buddhistYear,
                            'gmonth' => sprintf('%02d', $month),
                            'revision' => '',
                            'documentno' => $docNo,
                            'filename' => $filename,
                            'claim_submission_no' => $submissionNo,
                            'hname' => $hname,
                            'province_name' => $provinceName,
                            'datesend_from' => $dateFrom,
                            'datesend_to' => $dateTo,
                            'already_imported' => $alreadyImported,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Scan STM for UCS failed: ".$e->getMessage());
            }

            $fileList = array_values($stmFiles);
            $existingCount = collect($fileList)->where('already_imported', true)->count();
            $newCount = count($fileList) - $existingCount;

            return [
                'total_files' => count($fileList),
                'new_files' => $newCount,
                'existing_files' => $existingCount,
                'files' => $fileList,
            ];
        }

        $ceYearVal = $buddhistYear > 2400 ? ($buddhistYear - 543) : $buddhistYear;

        foreach ($serviceTypes as $serviceType) {
            $serviceType = strtoupper($serviceType);
            $personTypeVal = ($serviceType === 'IP' || $serviceType === '2') ? '2' : '1';
            try {
                $res = $this->request($client, 'POST', $this->statementListUrl(), [
                    'form_params' => [
                        'zone' => '06',
                        'province_id' => '2700',
                        'hcode' => $hcode,
                        'maininscl' => $maininscl,
                        'gyear' => (string) $ceYearVal,
                        'gmonth' => sprintf('%02d', $month),
                        'ddlPerson_type' => $personTypeVal,
                    ],
                    'headers' => [
                        'Referer' => $this->statementUrl(),
                    ],
                ]);

                $html = $res['body'];
                if (preg_match_all(
                    '/getReportNCHReportRepOFC\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]\s*\)/i',
                    $html,
                    $matches,
                    PREG_SET_ORDER
                )) {
                    foreach ($matches as $m) {
                        $itemHcode = $m[1] ?: $hcode;
                        $itemInscl = $m[2] ?: $maininscl;
                        $itemType = ($m[3] === '2' || str_contains($m[7] ?? '', '_IP')) ? '2' : '1';
                        $itemTypeLabel = ($itemType === '2') ? 'IP' : 'OP';
                        $itemGyear = $m[4] ?: (string) $ceYearVal;
                        $itemGmonth = $m[5] ?: sprintf('%02d', $month);
                        $itemRev = $m[6] ?? '01';
                        $itemDocNo = $m[7] ?? '';

                        $cleanMonth = sprintf('%02d', (int) $itemGmonth);
                        $cleanRev = sprintf('%02d', (int) $itemRev);

                        if ($this->scheme === 'ucs') {
                            $filename = "{$itemHcode}_{$itemTypeLabel}UCS{$itemGyear}{$cleanMonth}_{$cleanRev}.xls";
                            $submissionNo = "{$itemHcode}_{$itemTypeLabel}UCS{$itemGyear}{$cleanMonth}_{$cleanRev}";
                        } else {
                            if (filled($itemDocNo)) {
                                $filename = "STM_{$itemDocNo}.xls";
                                $submissionNo = $itemDocNo;
                            } else {
                                $filename = "STM_{$itemHcode}_{$itemTypeLabel}{$itemGyear}{$cleanMonth}_{$cleanRev}.xls";
                                $submissionNo = "{$itemHcode}_{$itemTypeLabel}{$itemGyear}{$cleanMonth}_{$cleanRev}";
                            }
                        }

                        $alreadyImported = StmImport::query()
                            ->where('claim_submission_no', $submissionNo)
                            ->orWhere('filename', $filename)
                            ->exists();

                        $stmFiles[$submissionNo] = [
                            'hcode' => $itemHcode,
                            'maininscl' => $itemInscl,
                            'person_type' => $itemType,
                            'person_type_label' => $itemTypeLabel,
                            'gyear' => $itemGyear,
                            'gmonth' => $itemGmonth,
                            'revision' => $itemRev,
                            'documentno' => $itemDocNo,
                            'filename' => $filename,
                            'claim_submission_no' => $submissionNo,
                            'already_imported' => $alreadyImported,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Scan STM for {$maininscl} {$serviceType} failed: ".$e->getMessage());
            }
        }

        $fileList = array_values($stmFiles);
        $existingCount = collect($fileList)->where('already_imported', true)->count();
        $newCount = count($fileList) - $existingCount;

        return [
            'total_files' => count($fileList),
            'new_files' => $newCount,
            'existing_files' => $existingCount,
            'files' => $fileList,
        ];
    }

    /**
     * ดาวน์โหลดและนำเข้าไฟล์ Statement (STM) รายการเดี่ยว
     *
     * @param  array{hcode?:string,maininscl?:string,person_type?:string,gyear?:string,gmonth?:string,revision?:string,documentno?:string,filename?:string}  $item
     */
    public function downloadAndImportStmFile(
        array $item,
        StmFileImportService $importer,
        ?string $notes = null
    ): array {
        $state = $this->loadSession();
        if (($state['phase'] ?? null) !== 'authenticated') {
            throw new RuntimeException('ยังไม่ได้ login สำเร็จ — เริ่มเข้าสู่ระบบและกรอก OTP ก่อน');
        }

        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);

        $hcode = $item['hcode'] ?? '14689';
        $maininscl = $item['maininscl'] ?? 'OFC';
        $personType = $item['person_type'] ?? '1';
        $gyear = $item['gyear'] ?? '';
        $gmonth = $item['gmonth'] ?? '';
        $revision = $item['revision'] ?? '01';
        $documentno = $item['documentno'] ?? '';
        $filename = $item['filename'] ?? (filled($documentno) ? "STM_{$documentno}.xls" : "STM_{$hcode}_{$personType}{$gyear}{$gmonth}_{$revision}.xls");

        $postUrl = $this->statementDownloadUrl();

        if ($this->scheme === 'ucs') {
            $personTypeNum = ($item['person_type_num'] ?? null)
                ?: (($item['person_type'] ?? '') === 'IP' || ($item['person_type'] ?? '') === '2' ? '2' : '1');
            $formParams = [
                'document_no' => $item['documentno'] ?? $item['claim_submission_no'] ?? '',
                'person_type' => (string) $personTypeNum,
                'hcode' => $hcode,
                'hname' => $item['hname'] ?? '14689 รพ.ค่ายสุรสิงหนาท',
                'province_name' => $item['province_name'] ?? '2700 สระแก้ว',
                'datesend_from' => $item['datesend_from'] ?? '',
                'datesend_to' => $item['datesend_to'] ?? '',
            ];
        } else {
            $personTypeNum = (($item['person_type'] ?? '') === '2' || ($item['person_type'] ?? '') === 'IP') ? '2' : '1';
            $formParams = [
                'hcode' => $hcode,
                'maininscl' => $maininscl,
                'person_type' => $personTypeNum,
                'gyear' => $gyear,
                'gmonth' => $gmonth,
                'revision' => $revision,
                'documentno' => $documentno,
            ];
        }

        $res = $this->request($client, 'POST', $postUrl, [
            'raw' => true,
            'form_params' => $formParams,
            'headers' => [
                'Referer' => $this->statementUrl(),
            ],
        ]);

        $body = $res['body'];
        if ($body === '' || ! $this->looksLikeSpreadsheetBinary($body)) {
            throw new RuntimeException("ดาวน์โหลด Statement {$filename} ล้มเหลว (ได้หน้าเว็บเปล่าหรือ session หลุด)");
        }

        $dir = 'finance/stm';
        Storage::disk('local')->makeDirectory($dir);
        $storedName = 'stm_'.now()->format('Ymd_His').'_'.uniqid().'.xls';
        $storedRel = $dir.'/'.$storedName;
        Storage::disk('local')->put($storedRel, $body);
        $absolute = Storage::disk('local')->path($storedRel);

        $importResult = $importer->importFromAbsolutePath(
            $absolute,
            $filename,
            $storedRel,
            $notes ?: 'e-Claim Auto Statement Sync'
        );

        $state['cookies'] = $this->exportCookies($jar);
        $this->storeSession($state);

        return [
            'filename' => $filename,
            'claim_submission_no' => $importResult['import']->claim_submission_no,
            'updated' => $importResult['updated'],
            'import_id' => $importResult['import']->id,
            'detail_count' => $importResult['import']->detail_count,
            'total_approved' => (float) $importResult['import']->total_approved,
        ];
    }

    /**
     * สแกนและดาวน์โหลดพร้อมนำเข้าไฟล์ STM ใหม่ทั้งหมด
     *
     * @return array{scanned:int,new:int,downloaded:int,imported:int,items:list<mixed>,failures:list<string>}
     */
    public function downloadAndImportAllStmFiles(
        StmFileImportService $importer,
        ?int $year = null,
        ?int $month = null,
        ?string $notes = null,
        bool $skipExisting = true
    ): array {
        $scan = $this->scanStmFiles($year, $month);
        $downloaded = [];
        $imported = [];
        $failures = [];

        foreach ($scan['files'] as $item) {
            if ($skipExisting && ! empty($item['already_imported'])) {
                continue;
            }

            try {
                $result = $this->downloadAndImportStmFile($item, $importer, $notes);
                $downloaded[] = $result['filename'];
                $imported[] = $result;
            } catch (\Throwable $e) {
                $failures[] = ($item['filename'] ?? 'STM').' — '.$e->getMessage();
                Log::warning('Download STM failed', [
                    'item' => $item,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'scanned' => $scan['total_files'],
            'new' => $scan['new_files'],
            'downloaded' => count($downloaded),
            'imported' => count($imported),
            'items' => $imported,
            'failures' => $failures,
        ];
    }


    public function validationUrl(): string
    {
        if (\App\Support\Finance\ClaimScheme::exists($this->scheme)) {
            return $this->url(\App\Support\Finance\ClaimScheme::validationPath($this->scheme));
        }

        return $this->url((string) config('cgd_eclaim.validation_path'));
    }

    /**
     * เปิดหน้า ValidationMainAction ตาม maininscl ของ scheme (ofc / lgo)
     *
     * @return array{body:string,url:string,status:int}
     */
    private function openValidationOfcPage(Client $client, ?int $year = null, ?int $month = null): array
    {
        $maininscl = $this->maininscl();
        $validationUrl = $this->validationUrl();
        // บังคับ maininscl ตาม scheme
        if (! str_contains(strtolower($validationUrl), 'maininscl=')) {
            $validationUrl .= (str_contains($validationUrl, '?') ? '&' : '?').'maininscl='.$maininscl;
        } else {
            $validationUrl = preg_replace('/maininscl=[^&]*/i', 'maininscl='.$maininscl, $validationUrl) ?: $validationUrl;
        }

        $page = $this->request($client, 'GET', $validationUrl, [
            'headers' => ['Referer' => $this->url('/webComponent/')],
        ]);

        if ($this->looksLikeValidationErrorPage($page['body'])
            || $this->looksLikeLoginGate($page['body'], $page['url'])
            || ! $this->looksLikeValidationContent($page['body'], $page['url'])) {
            $this->storeDebugHtml('validation_unauthorized', $page['body']);
            throw new RuntimeException(
                'ยังเข้าหน้า Validation OFC ไม่ได้ (session หมดหรือยัง login ไม่สำเร็จ) — เริ่มเข้าสู่ระบบใหม่แล้วกรอก OTP อีกครั้ง'
            );
        }

        if ($year && $month) {
            $page = $this->filterValidationByPeriod($client, $page, $year, $month);
            if ($this->looksLikeValidationErrorPage($page['body'])
                || $this->looksLikeLoginGate($page['body'], $page['url'])
                || ! $this->looksLikeValidationContent($page['body'], $page['url'])) {
                $this->storeDebugHtml('validation_after_period', $page['body']);
                throw new RuntimeException('เลือกเดือนบนหน้า Validation OFC ไม่สำเร็จ — session อาจหลุด');
            }
        }

        return $page;
    }

    /**
     * จำลองการเลือกเดือนแล้วกด "แสดงข้อมูล"
     * บนเว็บจริงจะไปที่ ValidationMainAction.do?...
     *
     * @param  array{body:string,url:string,status:int}  $page
     * @return array{body:string,url:string,status:int}
     */
    private function filterValidationByPeriod(Client $client, array $page, int $year, int $month): array
    {
        $this->storeDebugHtml('validation_before_show_'.sprintf('%04d%02d', $year, $month), $page['body']);
        $this->storeDebugMeta('validation_before_show_'.sprintf('%04d%02d', $year, $month), [
            'url' => $page['url'],
            'forms' => $this->summarizeForms($page['body'], $page['url']),
        ]);

        $periodForm = $this->extractPeriodForm($page['body'], $page['url']);
        if (! $periodForm) {
            // fallback: GET ตรง ๆ แบบที่ browser แสดงหลังกดแสดงข้อมูล
            return $this->request($client, 'GET', $this->buildShowDataUrl($page['url'] ?: $this->validationUrl(), $year, $month), [
                'headers' => ['Referer' => $page['url']],
            ]);
        }

        $fields = $periodForm['fields'];
        $this->applyPeriodFields($fields, $year, $month, $periodForm['select_options'] ?? []);

        // สำคัญ: Struts มักใช้ name ของปุ่ม submit เป็นตัวเลือก action เช่น method=แสดงข้อมูล
        $submit = $this->pickShowDataSubmit($periodForm['submits'] ?? []);
        if ($submit) {
            $fields[$submit['name']] = $submit['value'];
        } elseif (! isset($fields['method'])) {
            $fields['method'] = 'แสดงข้อมูล';
        }

        if (! isset($fields['maininscl']) || $fields['maininscl'] === '') {
            $fields['maininscl'] = $this->maininscl();
        }

        // form action="?" บนเว็บ = submit กลับ ValidationMainAction.do ปัจจุบัน
        $action = $periodForm['action'] ?: $page['url'];
        if (
            ! $action
            || str_ends_with($action, '/?')
            || str_ends_with($action, '/validation/?')
            || ! str_contains(strtolower($action), 'validationmainaction.do')
        ) {
            $action = $this->url('/webComponent/validation/ValidationMainAction.do');
        }

        $httpMethod = strtoupper($periodForm['method'] ?? 'GET');
        if (! in_array($httpMethod, ['GET', 'POST'], true)) {
            $httpMethod = 'GET';
        }

        $this->storeDebugMeta('validation_show_payload_'.sprintf('%04d%02d', $year, $month), [
            'http_method' => $httpMethod,
            'action' => $action,
            'fields' => $fields,
            'submit' => $submit,
        ]);

        if ($httpMethod === 'GET') {
            $url = $this->mergeQuery($action, $fields);

            return $this->request($client, 'GET', $url, [
                'headers' => ['Referer' => $page['url']],
            ]);
        }

        // POST พร้อมคง maininscl บน query ด้วย
        $postUrl = $action;
        if (! str_contains(strtolower($postUrl), 'maininscl=')) {
            $postUrl = $this->mergeQuery($postUrl, ['maininscl' => $this->maininscl()]);
        }

        return $this->request($client, 'POST', $postUrl, [
            'form_params' => $fields,
            'headers' => ['Referer' => $page['url']],
        ]);
    }

    /**
     * @return array{name:string,value:string}|null
     */
    private function pickShowDataSubmit(array $submits): ?array
    {
        $preferred = ['แสดงข้อมูล', 'ค้นหา', 'search', 'query', 'list', 'แสดง', 'ตกลง', 'ok'];
        foreach ($preferred as $want) {
            foreach ($submits as $submit) {
                $name = (string) ($submit['name'] ?? '');
                $value = (string) ($submit['value'] ?? '');
                if ($name === '' && $value === '') {
                    continue;
                }
                if (strcasecmp($value, $want) === 0 || str_contains(mb_strtolower($value), mb_strtolower($want))) {
                    return [
                        'name' => $name !== '' ? $name : 'method',
                        'value' => $value !== '' ? $value : $want,
                    ];
                }
                if (strcasecmp($name, $want) === 0) {
                    return [
                        'name' => $name,
                        'value' => $value !== '' ? $value : 'แสดงข้อมูล',
                    ];
                }
            }
        }

        // ถ้ามี submit เดียวที่มี name ให้ใช้ตัวนั้น
        foreach ($submits as $submit) {
            if (! empty($submit['name'])) {
                return [
                    'name' => (string) $submit['name'],
                    'value' => (string) ($submit['value'] ?: 'แสดงข้อมูล'),
                ];
            }
        }

        return null;
    }

    private function buildShowDataUrl(string $url, int $year, int $month): string
    {
        $buddhist = $year + 543;
        $mm = sprintf('%02d', $month);

        return $this->mergeQuery($url, [
            'maininscl' => $this->maininscl(),
            'month' => $mm,
            'year' => (string) $buddhist,
            'yyyy' => (string) $buddhist,
            'mm' => $mm,
            'method' => 'แสดงข้อมูล',
        ]);
    }

    /**
     * @param  array<string,scalar|null>  $params
     */
    private function mergeQuery(string $url, array $params): string
    {
        $parts = parse_url($url) ?: [];
        parse_str($parts['query'] ?? '', $query);
        foreach ($params as $k => $v) {
            if ($v === null) {
                continue;
            }
            $query[$k] = $v;
        }
        $base = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? 'eclaim.nhso.go.th')
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '/webComponent/validation/ValidationMainAction.do');

        return $base.'?'.http_build_query($query);
    }

    /**
     * @return array{
     *   action:?string,
     *   method:string,
     *   fields:array<string,string>,
     *   submits:list<array{name:?string,value:string}>,
     *   select_options:array<string,list<string>>
     * }|null
     */
    private function extractPeriodForm(string $html, string $baseUrl): ?array
    {
        if (! preg_match_all('/<form\b[^>]*>.*?<\/form>/is', $html, $formMatches)) {
            return null;
        }

        $best = null;
        $bestScore = -1;
        foreach ($formMatches[0] as $formHtml) {
            if (str_contains($formHtml, 'name="frmErr"') || str_contains($formHtml, "name='frmErr'")) {
                continue;
            }
            $parsed = $this->parseFormHtmlDetailed($formHtml, $baseUrl);
            if ($parsed === null || ($parsed['fields'] === [] && $parsed['submits'] === [])) {
                continue;
            }

            $score = 0;
            foreach (array_keys($parsed['fields']) as $key) {
                $lk = strtolower((string) $key);
                if (str_contains($lk, 'month') || $lk === 'mm') {
                    $score += 40;
                }
                if (str_contains($lk, 'year') || $lk === 'yyyy' || $lk === 'yy') {
                    $score += 40;
                }
                if (str_contains($lk, 'period') || str_contains($lk, 'yyyymm')) {
                    $score += 50;
                }
                if (str_contains($lk, 'maininscl')) {
                    $score += 25;
                }
            }
            foreach ($parsed['submits'] as $submit) {
                $blob = mb_strtolower(($submit['name'] ?? '').' '.($submit['value'] ?? ''));
                if (str_contains($blob, 'แสดงข้อมูล') || str_contains($blob, 'search') || str_contains($blob, 'ค้นหา')) {
                    $score += 80;
                }
            }
            if (str_contains(mb_strtolower($formHtml), 'แสดงข้อมูล')) {
                $score += 60;
            }
            if (str_contains(strtolower($parsed['action'] ?? ''), 'validationmainaction')) {
                $score += 30;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $parsed;
            }
        }

        return $bestScore >= 40 ? $best : null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function summarizeForms(string $html, string $baseUrl): array
    {
        if (! preg_match_all('/<form\b[^>]*>.*?<\/form>/is', $html, $formMatches)) {
            return [];
        }

        $out = [];
        foreach ($formMatches[0] as $i => $formHtml) {
            $parsed = $this->parseFormHtmlDetailed($formHtml, $baseUrl);
            if (! $parsed) {
                continue;
            }
            $out[] = [
                'index' => $i,
                'action' => $parsed['action'],
                'method' => $parsed['method'],
                'fields' => $parsed['fields'],
                'submits' => $parsed['submits'],
                'select_options' => $parsed['select_options'],
            ];
        }

        return $out;
    }

    private function storeDebugMeta(string $label, array $meta): void
    {
        try {
            $rel = 'finance/cgd-stm/debug/'.$label.'_'.now()->format('Ymd_His').'.json';
            Storage::disk('local')->put($rel, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } catch (\Throwable) {
            // ignore
        }
    }

    private function validationResultTableEmpty(string $html): bool
    {
        if (! preg_match('/<table[^>]*id=["\']content2["\'][^>]*>(.*?)<\/table>/is', $html, $m)) {
            return true;
        }

        return ! preg_match('/<tbody\b[^>]*>\s*<tr\b/is', $m[1]);
    }

    /**
     * @param  list<array{url:string,filename:string}>  $links
     * @return array{0:list<array{url:string,filename:string}>,1:int}
     */
    private function partitionAllowedRepLinks(array $links): array
    {
        $allowed = [];
        $skipped = 0;
        foreach ($links as $link) {
            $name = (string) ($link['filename'] ?? '');
            if (CgdClaimFilenameGuard::isAllowedRep($name, $this->scheme)) {
                $allowed[] = $link;
            } else {
                $skipped++;
                Log::info('CGD NHSO skip Excel (filename prefix)', [
                    'filename' => $name,
                    'required_prefix' => CgdClaimFilenameGuard::repPrefixHint($this->scheme),
                    'scheme' => $this->scheme,
                ]);
            }
        }

        return [$allowed, $skipped];
    }

    /**
     * แปลง Token ชื่อไฟล์/เลขเอกสาร สำหรับเปรียบเทียบความซ้ำซ้อนกับตาราง finance_cgd_stm_batches
     * ตัด extension (.ecd, .xls, .xlsx, .csv) และ prefix 'rep_' ออก พร้อมแปลงเป็นพิมพ์เล็ก
     */
    public function normalizeReportToken(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/\.(xls|xlsx|csv|ecd)$/i', '', trim($base));
        $clean = preg_replace('/^rep_/i', '', (string) $clean);

        return mb_strtolower((string) $clean);
    }

    /**
     * โหลดรายการ batch ที่มีอยู่แล้วของ scheme นี้มาทำ lookup map ในหน่วยความจำ (Single Query)
     *
     * @return array<string, CgdStmBatch>
     */
    public function loadExistingBatchLookup(): array
    {
        $batches = CgdStmBatch::query()
            ->forScheme($this->scheme)
            ->select(['id', 'filename', 'document_no', 'row_count', 'total_approved', 'total_claim', 'created_at', 'status'])
            ->get();

        $lookup = [];
        foreach ($batches as $b) {
            if ($b->filename) {
                $token = $this->normalizeReportToken($b->filename);
                if ($token !== '') {
                    $lookup[$token] = $b;
                }
            }
            if ($b->document_no) {
                $docToken = $this->normalizeReportToken($b->document_no);
                if ($docToken !== '') {
                    $lookup[$docToken] = $b;
                }
            }
            if (preg_match('/(\d{8}_\d+)/', (string) ($b->filename ?: $b->document_no), $m)) {
                $lookup['run_'.$m[1]] = $b;
            }
        }

        return $lookup;
    }

    /**
     * ค้นหาว่าชื่อไฟล์หรือ Token นี้มี batch เดิมในระบบแล้วหรือไม่
     *
     * @param  array<string, CgdStmBatch>  $lookup
     */
    public function matchExistingBatch(string $filename, array $lookup): ?CgdStmBatch
    {
        $token = $this->normalizeReportToken($filename);
        if (isset($lookup[$token])) {
            return $lookup[$token];
        }

        if (preg_match('/(\d{8}_\d+)/', $filename, $m)) {
            if (isset($lookup['run_'.$m[1]])) {
                return $lookup['run_'.$m[1]];
            }
        }

        return null;
    }

    /**
     * ตรวจสอบรายการไฟล์บนหน้า Validation OFC ของเดือนเป้าหมาย และจับคู่กับฐานข้อมูล
     *
     * @return array{
     *   total_files: int,
     *   allowed_files: int,
     *   new_files: int,
     *   existing_files: int,
     *   skipped_wrong_name: int,
     *   scanned_at: string,
     *   files: list<array{
     *     filename: string,
     *     base_name: string,
     *     url: string,
     *     already_downloaded: bool,
     *     batch: ?array{id: int, document_no: ?string, row_count: int, total_approved: float, created_at: string}
     *   }>
     * }
     */
    public function scanFiles(?int $year = null, ?int $month = null): array
    {
        $state = $this->loadSession();
        if (($state['phase'] ?? null) !== 'authenticated') {
            throw new RuntimeException('ยังไม่ได้ login สำเร็จ — เริ่มเข้าสู่ระบบและกรอก OTP ก่อน');
        }

        $year = $year ?: (int) ($state['year'] ?? date('Y'));
        $month = $month ?: (int) ($state['month'] ?? date('n'));
        $jar = $this->importCookies($state['cookies'] ?? []);
        $client = $this->client($jar);

        $page = $this->openValidationOfcPage($client, $year, $month);
        $html = $page['body'];
        $baseUrl = $page['url'];

        $allLinks = $this->extractExcelExportLinks($html, $baseUrl);
        [$allowedLinks, $skippedWrongName] = $this->partitionAllowedRepLinks($allLinks);

        $lookup = $this->loadExistingBatchLookup();
        $files = [];
        $existingCount = 0;
        $newCount = 0;

        foreach ($allowedLinks as $link) {
            $fname = $link['filename'];
            $existing = $this->matchExistingBatch($fname, $lookup);
            $isExisting = $existing !== null;

            if ($isExisting) {
                $existingCount++;
            } else {
                $newCount++;
            }

            $files[] = [
                'filename' => $fname,
                'base_name' => pathinfo($fname, PATHINFO_FILENAME),
                'url' => $link['url'],
                'already_downloaded' => $isExisting,
                'batch' => $existing ? [
                    'id' => (int) $existing->id,
                    'document_no' => $existing->document_no,
                    'row_count' => (int) $existing->row_count,
                    'total_approved' => (float) $existing->total_approved,
                    'created_at' => optional($existing->created_at)->toIso8601String() ?? '',
                ] : null,
            ];
        }

        $summary = [
            'total_files' => count($allLinks),
            'allowed_files' => count($allowedLinks),
            'new_files' => $newCount,
            'existing_files' => $existingCount,
            'skipped_wrong_name' => $skippedWrongName,
            'files' => $files,
            'scanned_at' => now()->toIso8601String(),
        ];

        $state['scanned_summary'] = $summary;
        $state['cookies'] = $this->exportCookies($jar);
        $state['validation_url'] = $baseUrl;
        $this->storeSession($state);

        return $summary;
    }

    /**
     * ดึงเฉพาะคอลัมน์ Excel File:
     * /webComponent/invoice/InvoiceReportExcelAction.do?status=excel&filename=...
     * (ข้ามตัวเลขผ่าน/ไม่ผ่าน และไฟล์ .ecd จาก GetFileAction)
     *
     * @return list<array{url:string,filename:string}>
     */
    private function extractExcelExportLinks(string $html, string $baseUrl): array
    {
        $scope = $html;
        if (preg_match('/<table[^>]*id=["\']content2["\'][^>]*>(.*?)<\/table>/is', $html, $table)) {
            $scope = $table[1];
        }

        $links = [];
        if (! preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $scope, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $m) {
            $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $abs = $this->absolutize($href, $baseUrl);
            $hay = mb_strtolower($abs.' '.$text);

            if (! str_contains($hay, 'invoicereportexcelaction.do')) {
                continue;
            }
            if (! str_contains($hay, 'status=excel') && ! str_contains($hay, 'download excel')) {
                // ยังรับถ้าเป็น InvoiceReportExcelAction ชัดเจน
                if (! str_contains($hay, 'invoicereportexcelaction')) {
                    continue;
                }
            }

            $query = [];
            parse_str(parse_url($abs, PHP_URL_QUERY) ?: '', $query);
            $baseName = (string) ($query['filename'] ?? $query['fileName'] ?? '');
            $baseName = $baseName !== '' ? basename($baseName) : '';
            $baseName = preg_replace('/\.ecd$/i', '', $baseName) ?: ('invoice_'.substr(sha1($abs), 0, 10));
            $filename = $baseName.'.xls';

            $links[$abs] = [
                'url' => $abs,
                'filename' => $filename,
            ];
        }

        return array_values($links);
    }

    private function looksLikeValidationErrorPage(string $html): bool
    {
        $hay = mb_strtolower($html);

        return str_contains($hay, 'error page')
            || str_contains($hay, 'name="frmerr"')
            || str_contains($hay, "name='frmerr'")
            || (str_contains($hay, 'ไม่สามารถ') && str_contains($hay, 'เข้าสู่ระบบ'));
    }

    private function looksLikeLoginGate(string $html, string $url): bool
    {
        $hay = mb_strtolower($html.' '.$url);
        if (str_contains($hay, 'kc-form-login') || str_contains($hay, 'loginssaction') || str_contains($hay, 'openid-connect/auth')) {
            return true;
        }

        return str_contains($hay, 'iam.nhso.go.th') && str_contains($hay, 'login');
    }

    private function storeDebugHtml(string $label, string $html): void
    {
        try {
            $rel = 'finance/cgd-stm/debug/'.$label.'_'.now()->format('Ymd_His').'.html';
            Storage::disk('local')->put($rel, $html);
        } catch (\Throwable) {
            // ignore
        }
    }

    public function currentSession(): ?array
    {
        $state = Cache::get($this->cacheKey());
        if (! is_array($state)) {
            return null;
        }

        return $this->publicSession($state);
    }

    public function clearSession(): void
    {
        Cache::forget($this->cacheKey());
    }

    private function assertConfigured(?string $overrideUsername = null, ?string $overridePassword = null): void
    {
        if (! $this->isConfigured($overrideUsername, $overridePassword)) {
            throw new RuntimeException(
                'ยังไม่ได้ตั้งค่า CGD_ECLAIM_USERNAME / CGD_ECLAIM_PASSWORD หรือยังไม่ได้ระบุรหัสผ่าน e-Claim'
            );
        }
    }

    private function assertPeriod(int $year, int $month): void
    {
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new RuntimeException('เดือน/ปี ไม่ถูกต้อง');
        }
    }

    private function client(CookieJar $jar): Client
    {
        return new Client([
            'cookies' => $jar,
            'timeout' => (int) config('cgd_eclaim.timeout', 90),
            'connect_timeout' => 20,
            'http_errors' => false,
            'allow_redirects' => [
                'max' => 8,
                'track_redirects' => true,
            ],
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'th-TH,th;q=0.9,en;q=0.8',
            ],
            'verify' => (bool) config('cgd_eclaim.verify_ssl', false),
        ]);
    }

    /**
     * @param  array<string,mixed>  $options
     * @return array{body:string,url:string,status:int}
     */
    private function request(Client $client, string $method, string $url, array $options = []): array
    {
        $raw = (bool) ($options['raw'] ?? false);
        unset($options['raw']);

        $res = $client->request($method, $url, $options);
        $effective = $url;
        $hist = $res->getHeader('X-Guzzle-Redirect-History');
        if ($hist !== []) {
            $effective = (string) end($hist);
        }

        return [
            'body' => (string) $res->getBody(),
            'url' => $effective,
            'status' => $res->getStatusCode(),
        ];
    }

    private function url(string $path): string
    {
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim((string) config('cgd_eclaim.base_url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * @return array{action:?string,fields:array<string,string>}|null
     */
    private function extractFormById(string $html, string $formId, string $baseUrl): ?array
    {
        $id = preg_quote($formId, '/');
        if (! preg_match('/<form\b[^>]*\bid=["\']'.$id.'["\'][^>]*>.*?<\/form>/is', $html, $m)
            && ! preg_match('/<form\b[^>]*\bid=["\']'.$id.'["\'][^>]*>.*$/is', $html, $m)) {
            return null;
        }

        return $this->parseFormHtml($m[0], $baseUrl);
    }

    /**
     * @return array{action:?string,fields:array<string,string>}|null
     */
    private function extractLoginForm(string $html, string $baseUrl): ?array
    {
        return $this->extractFormById($html, 'kc-form-login', $baseUrl)
            ?? $this->extractForm($html, $baseUrl);
    }

    /**
     * @return array{action:?string,fields:array<string,string>}|null
     */
    private function extractForm(string $html, string $baseUrl): ?array
    {
        if (! preg_match_all('/<form\b[^>]*>.*?<\/form>/is', $html, $formMatches)) {
            return null;
        }

        $best = null;
        $bestScore = -1;

        foreach ($formMatches[0] as $formHtml) {
            $parsed = $this->parseFormHtml($formHtml, $baseUrl);
            if ($parsed === null || $parsed['fields'] === []) {
                continue;
            }

            $fields = $parsed['fields'];
            $score = count($fields);
            $blob = strtolower(implode(' ', array_keys($fields)).' '.($parsed['action'] ?? ''));
            if ($this->guessField($fields, ['password', 'pass', 'pwd'])) {
                $score += 50;
            }
            if ($this->guessField($fields, ['username', 'user', 'userid'])) {
                $score += 30;
            }
            if ($this->guessField($fields, ['otp', 'totp', 'token', 'authcode', 'code'])) {
                $score += 40;
            }
            if (str_contains($blob, 'login') || str_contains($blob, 'authenticate')) {
                $score += 10;
            }
            // ข้ามฟอร์ม error ของ e-Claim
            if (str_contains($formHtml, 'name="frmErr"') || str_contains($formHtml, "name='frmErr'")) {
                $score -= 100;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $parsed;
            }
        }

        return $bestScore >= 0 ? $best : null;
    }

    /**
     * @return array{action:?string,fields:array<string,string>}|null
     */
    private function parseFormHtml(string $formHtml, string $baseUrl): ?array
    {
        $detailed = $this->parseFormHtmlDetailed($formHtml, $baseUrl);
        if ($detailed === null) {
            return null;
        }

        return [
            'action' => $detailed['action'],
            'fields' => $detailed['fields'],
        ];
    }

    /**
     * @return array{
     *   action:?string,
     *   method:string,
     *   fields:array<string,string>,
     *   submits:list<array{name:?string,value:string}>,
     *   select_options:array<string,list<string>>
     * }|null
     */
    private function parseFormHtmlDetailed(string $formHtml, string $baseUrl): ?array
    {
        $action = null;
        if (preg_match('/<form\b[^>]*\baction=["\']([^"\']*)["\']/i', $formHtml, $m)) {
            $action = $this->absolutize(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $baseUrl);
        } elseif (preg_match('/<form\b[^>]*>/i', $formHtml)) {
            // action ว่าง = submit ไป path ปัจจุบัน (ตามที่เว็บไป ValidationMainAction.do?)
            $action = $this->url('/webComponent/validation/ValidationMainAction.do');
        }

        $method = 'GET';
        if (preg_match('/<form\b[^>]*\bmethod=["\']([^"\']+)["\']/i', $formHtml, $mm)) {
            $method = strtoupper($mm[1]);
        }

        $fields = [];
        $submits = [];
        if (preg_match_all('/<input\b[^>]*>/i', $formHtml, $inputs)) {
            foreach ($inputs[0] as $input) {
                $type = 'text';
                if (preg_match('/\btype=["\']([^"\']+)["\']/i', $input, $typeM)) {
                    $type = strtolower($typeM[1]);
                }
                $name = null;
                if (preg_match('/\bname=["\']([^"\']+)["\']/i', $input, $nameM)) {
                    $name = $nameM[1];
                }
                $value = '';
                if (preg_match('/\bvalue=["\']([^"\']*)["\']/i', $input, $valM)) {
                    $value = html_entity_decode($valM[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }

                if (in_array($type, ['submit', 'image'], true)) {
                    $submits[] = ['name' => $name, 'value' => $value !== '' ? $value : 'Submit'];
                    continue;
                }
                if (in_array($type, ['button', 'file', 'reset'], true)) {
                    continue;
                }
                if ($name === null) {
                    continue;
                }
                $fields[$name] = $value;
            }
        }

        // <button type="submit">แสดงข้อมูล</button>
        if (preg_match_all('/<button\b([^>]*)>(.*?)<\/button>/is', $formHtml, $buttons, PREG_SET_ORDER)) {
            foreach ($buttons as $btn) {
                $attrs = $btn[1];
                $label = trim(html_entity_decode(strip_tags($btn[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $type = 'submit';
                if (preg_match('/\btype=["\']([^"\']+)["\']/i', $attrs, $tm)) {
                    $type = strtolower($tm[1]);
                }
                if ($type !== 'submit') {
                    continue;
                }
                $name = null;
                if (preg_match('/\bname=["\']([^"\']+)["\']/i', $attrs, $nm)) {
                    $name = $nm[1];
                }
                $value = $label;
                if (preg_match('/\bvalue=["\']([^"\']*)["\']/i', $attrs, $vm)) {
                    $value = html_entity_decode($vm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                $submits[] = ['name' => $name, 'value' => $value !== '' ? $value : 'แสดงข้อมูล'];
            }
        }

        $selectOptions = [];
        if (preg_match_all('/<select\b[^>]*name=["\']([^"\']+)["\'][^>]*>.*?<\/select>/is', $formHtml, $selects, PREG_SET_ORDER)) {
            foreach ($selects as $sel) {
                $name = $sel[1];
                $options = [];
                if (preg_match_all('/<option\b[^>]*value=["\']([^"\']*)["\'][^>]*>/i', $sel[0], $opts)) {
                    foreach ($opts[1] as $optVal) {
                        $options[] = html_entity_decode($optVal, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }
                $selectOptions[$name] = $options;

                $selected = '';
                if (preg_match('/<option\b[^>]*selected\b[^>]*value=["\']([^"\']*)["\']/i', $sel[0], $opt)
                    || preg_match('/<option\b[^>]*value=["\']([^"\']*)["\'][^>]*selected\b/i', $sel[0], $opt)
                    || preg_match('/<option\b[^>]*value=["\']([^"\']*)["\']/i', $sel[0], $opt)) {
                    $selected = html_entity_decode($opt[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                $fields[$name] = $selected;
            }
        }

        return [
            'action' => $action,
            'method' => $method,
            'fields' => $fields,
            'submits' => $submits,
            'select_options' => $selectOptions,
        ];
    }

    private function looksLikeConfigureTotp(string $html, string $url): bool
    {
        $hay = mb_strtolower($html.' '.$url);

        return str_contains($hay, 'configure_totp')
            || str_contains($hay, 'kc-totp-settings-form')
            || str_contains($hay, 'ตั้งค่า mobile authenticator')
            || str_contains($hay, 'totpsecret');
    }

    private function extractTotpSecretFromHtml(string $html): ?string
    {
        if (preg_match('/name=["\']totpSecret["\'][^>]*value=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/value=["\']([^"\']+)["\'][^>]*name=["\']totpSecret["\']/i', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }

    /**
     * @param  array<string,string>  $fields
     */
    private function guessField(array $fields, array $candidates): ?string
    {
        $keys = array_keys($fields);
        foreach ($candidates as $cand) {
            foreach ($keys as $key) {
                if (strcasecmp($key, $cand) === 0) {
                    return $key;
                }
            }
        }
        foreach ($candidates as $cand) {
            foreach ($keys as $key) {
                if (str_contains(strtolower($key), strtolower($cand))) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string,string>  $fields
     */
    private function firstEmptyTextField(array $fields): ?string
    {
        foreach ($fields as $key => $value) {
            if ($value === '' && ! preg_match('/pass|token|csrf|javax/i', $key)) {
                return $key;
            }
        }

        return null;
    }

    private function looksLikeOtpChallenge(string $html, string $url): bool
    {
        if ($this->looksLikeConfigureTotp($html, $url)) {
            return false;
        }

        $hay = mb_strtolower($html.' '.$url);
        if (str_contains($hay, 'kc-otp-login-form') || str_contains($hay, 'name="otp"') || str_contains($hay, "name='otp'")) {
            return true;
        }

        $needles = [
            'one-time', 'onetime', 'google auth',
            'รหัสยืนยัน', 'รหัส otp', 'รหัสผ่านครั้งเดียว', '2fa', 'two factor',
            'กรอกรหัสจากแอป', 'mobile authenticator',
        ];
        foreach ($needles as $n) {
            if (str_contains($hay, $n)) {
                return true;
            }
        }

        return false;
    }

    private function looksLoggedIn(string $html, string $url): bool
    {
        $hay = mb_strtolower($html.' '.$url);
        $iamHost = strtolower((string) config('cgd_eclaim.iam_host', 'iam.nhso.go.th'));
        if (str_contains($hay, $iamHost) && (str_contains($hay, 'login-actions') || str_contains($hay, 'openid-connect'))) {
            return false;
        }
        if (str_contains($hay, 'logout') || str_contains($hay, 'ออกจากระบบ')) {
            return true;
        }
        if (str_contains($hay, 'validationmainaction') || str_contains($hay, 'maininscl='.$this->maininscl())) {
            return true;
        }
        if (str_contains($hay, 'ผลการตอบกลับ') || str_contains($hay, 'ตรวจสอบ rep')) {
            return true;
        }
        // OAuth callback กลับ e-Claim (มี authorization code)
        if (str_contains(strtolower($url), 'eclaim.nhso.go.th')
            && (str_contains($url, 'code=') || str_contains($url, 'LoginAction.do'))) {
            return true;
        }

        return false;
    }

    private function canOpenValidation(Client $client): bool
    {
        try {
            $res = $this->request($client, 'GET', $this->validationUrl());
            if ($res['status'] >= 400) {
                return false;
            }
            if ($this->looksLikeValidationErrorPage($res['body']) || $this->looksLikeLoginGate($res['body'], $res['url'])) {
                return false;
            }
            if ($this->looksLikeOtpChallenge($res['body'], $res['url']) || $this->looksLikeConfigureTotp($res['body'], $res['url'])) {
                return false;
            }

            return $this->looksLikeValidationContent($res['body'], $res['url']);
        } catch (\Throwable) {
            return false;
        }
    }

    private function looksLikeValidationContent(string $html, string $url): bool
    {
        if ($this->looksLikeValidationErrorPage($html)) {
            return false;
        }

        $hay = mb_strtolower($html.' '.$url);
        $signals = [
            'ผลการตอบกลับ',
            'ข้อมูลผลการ',
            're-download',
            'redownload',
            'statement',
            'validationmainaction',
            'maininscl='.$this->maininscl(),
            'maininscl=lgo',
            'maininscl=ofc',
        ];
        $hits = 0;
        foreach ($signals as $s) {
            if (str_contains($hay, $s)) {
                $hits++;
            }
        }

        // ต้องมีสัญญาณของหน้า validation จริง ไม่ใช่แค่เมนูด้านข้างของ Error Page
        return $hits >= 2 && ! str_contains($hay, 'error page');
    }

    private function extractErrorHint(string $html): ?string
    {
        if (preg_match('/kc-feedback-text[^>]*>(.*?)<\//is', $html, $m)
            || preg_match('/<(?:div|span|p|font|li)[^>]*(?:error|alert|danger|msg|warning)[^>]*>(.*?)<\//is', $html, $m)) {
            $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text !== '') {
                return mb_substr($text, 0, 240);
            }
        }

        return null;
    }

    /**
     * @param  array<string,string>  $fields
     * @param  array<string,list<string>>  $selectOptions
     */
    private function applyPeriodFields(array &$fields, int $year, int $month, array $selectOptions = []): void
    {
        $ym = sprintf('%04d%02d', $year, $month);
        $ymBuddhist = sprintf('%04d%02d', $year + 543, $month);
        $y = (string) $year;
        $m = sprintf('%02d', $month);
        $mInt = (string) (int) $month; // e-Claim ใช้ 1-12 ไม่มี leading zero
        $buddhist = (string) ($year + 543);

        foreach ($fields as $key => $value) {
            $lk = strtolower($key);
            $options = $selectOptions[$key] ?? [];

            if (str_contains($lk, 'period') || str_contains($lk, 'yyyymm') || str_contains($lk, 'monthyear')) {
                $fields[$key] = $this->pickOptionValue($options, [$ymBuddhist, $ym, $buddhist.$m]) ?? $ymBuddhist;
                continue;
            }

            // e-Claim Validation ใช้ชื่อสั้น: ye = ปี พ.ศ., mo = เดือน
            if ($lk === 'ye' || str_contains($lk, 'year') || str_contains($lk, 'yyyy') || $lk === 'yy') {
                $useBuddhist = $lk === 'ye'
                    || ((int) $value > 2400)
                    || str_contains($lk, 'buddh')
                    || str_contains($lk, 'thai')
                    || $this->optionsLookBuddhist($options);
                $candidate = $useBuddhist ? $buddhist : $y;
                $fields[$key] = $this->pickOptionValue($options, [$candidate, $buddhist, $y]) ?? $candidate;
                continue;
            }

            if ($lk === 'mo' || str_contains($lk, 'month') || $lk === 'mm') {
                // options ของ mo เป็น "1".."12"
                $fields[$key] = $this->pickOptionValue($options, [$mInt, $m, (string) $month]) ?? $mInt;
            }
        }

        // บังคับตั้ง mo/ye ถ้ามีในฟอร์ม (กันพลาดชื่อสั้น)
        if (array_key_exists('mo', $fields)) {
            $fields['mo'] = $this->pickOptionValue($selectOptions['mo'] ?? [], [$mInt, $m]) ?? $mInt;
        }
        if (array_key_exists('ye', $fields)) {
            $fields['ye'] = $this->pickOptionValue($selectOptions['ye'] ?? [], [$buddhist, $y]) ?? $buddhist;
        }

        // อย่าเติม month/year ปลอมถ้าฟอร์มใช้ mo/ye อยู่แล้ว
        $hasMonth = array_key_exists('mo', $fields);
        $hasYear = array_key_exists('ye', $fields);
        foreach (array_keys($fields) as $key) {
            $lk = strtolower((string) $key);
            $hasMonth = $hasMonth || str_contains($lk, 'month') || $lk === 'mm';
            $hasYear = $hasYear || str_contains($lk, 'year') || $lk === 'yyyy' || $lk === 'yy';
        }
        if (! $hasMonth) {
            $fields['mo'] = $mInt;
        }
        if (! $hasYear) {
            $fields['ye'] = $buddhist;
        }

        // ลบ field ปลอมที่ server ไม่รู้จัก
        unset($fields['month'], $fields['year'], $fields['yyyy'], $fields['mm'], $fields['buddhaYear']);
    }

    /**
     * @param  list<string>  $options
     * @param  list<string>  $candidates
     */
    private function pickOptionValue(array $options, array $candidates): ?string
    {
        if ($options === []) {
            return $candidates[0] ?? null;
        }
        foreach ($candidates as $cand) {
            foreach ($options as $opt) {
                if ((string) $opt === (string) $cand) {
                    return (string) $opt;
                }
            }
        }
        // เทียบแบบไม่เอา leading zero
        foreach ($candidates as $cand) {
            foreach ($options as $opt) {
                if ((string) ((int) $opt) === (string) ((int) $cand) && is_numeric($opt) && is_numeric($cand)) {
                    return (string) $opt;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $options
     */
    private function optionsLookBuddhist(array $options): bool
    {
        foreach ($options as $opt) {
            if (is_numeric($opt) && (int) $opt > 2400) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{url:string,filename:string}>
     */
    private function extractDownloadLinks(string $html, string $baseUrl, ?int $year, ?int $month): array
    {
        $candidates = [];

        if (preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $candidates[] = [
                    'href' => html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'text' => trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                ];
            }
        }

        if (preg_match_all('/(?:location\.href|window\.open|downloadFile)\s*\(\s*["\']([^"\']+)["\']/i', $html, $js)) {
            foreach ($js[1] as $href) {
                $candidates[] = [
                    'href' => html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'text' => 'js-download',
                ];
            }
        }

        $ym = $year && $month ? sprintf('%04d%02d', $year, $month) : null;
        $ymDash = $year && $month ? sprintf('%04d-%02d', $year, $month) : null;
        $ymBuddhist = $year && $month ? sprintf('%04d%02d', $year + 543, $month) : null;

        $links = [];
        foreach ($candidates as $c) {
            $href = trim($c['href']);
            $text = $c['text'];
            if ($href === '' || str_starts_with(strtolower($href), 'javascript:void')) {
                continue;
            }
            if (preg_match('/javascript:\s*(?:location\.href|window\.open|downloadFile)\s*\(\s*[\'"]([^\'"]+)[\'"]/i', $href, $jm)) {
                $href = $jm[1];
            }

            $abs = $this->absolutize($href, $baseUrl);
            if ($this->isNavigationMenuUrl($abs, $text)) {
                continue;
            }

            $hay = mb_strtolower($href.' '.$text.' '.$abs);
            $hasExt = (bool) preg_match('/\.(xls|xlsx|csv|zip|rep|txt)(\?|$)/i', $href);
            $hasDownloadMethod = str_contains($hay, 'method=download')
                || str_contains($hay, 'reqcode=download')
                || str_contains($hay, 're-download')
                || str_contains($hay, 'redownload')
                || str_contains($hay, 'downloadfile')
                || str_contains($hay, 'downloadrep')
                || str_contains($hay, 'getfile');
            $hasFileParam = (bool) preg_match('/[?&](filename|file|fileName|attach|repno|rep_no|tid)=/i', $href);
            // คอลัมน์ Rep File / Excel File ในตาราง #content2
            $inResultTable = str_contains($hay, 'validation')
                && (str_contains($hay, 'download') || str_contains($hay, 'excel') || str_contains($hay, 'rep'));

            // รับเฉพาะลิงก์ที่น่าจะเป็นไฟล์จริง ไม่ใช่แค่ข้อความ "ดาวน์โหลด" ในเมนู
            if (! $hasExt && ! $hasDownloadMethod && ! $hasFileParam && ! $inResultTable) {
                continue;
            }

            $filename = $this->guessDownloadFilename($abs, $text);
            $score = 1;
            if ($ym && (str_contains($hay, strtolower($ym)) || str_contains($hay, strtolower((string) $ymDash)) || ($ymBuddhist && str_contains($hay, strtolower($ymBuddhist))))) {
                $score = 3;
            } elseif ($hasExt || $hasFileParam) {
                $score = 2;
            }

            $links[] = [
                'url' => $abs,
                'filename' => $filename,
                'score' => $score,
            ];
        }

        $matched = array_values(array_filter($links, fn ($l) => ($l['score'] ?? 0) >= 3));
        $strong = array_values(array_filter($links, fn ($l) => ($l['score'] ?? 0) >= 2));
        // ห้าม fallback ไปลิงก์เมนู score ต่ำ — ถ้าไม่มีไฟล์จริงให้คืนว่าง
        $use = $matched !== [] ? $matched : $strong;

        $unique = [];
        foreach ($use as $item) {
            $unique[$item['url']] = [
                'url' => $item['url'],
                'filename' => $item['filename'],
            ];
        }

        return array_values($unique);
    }

    private function isNavigationMenuUrl(string $url, string $text): bool
    {
        $hay = mb_strtolower($url.' '.$text);
        $blocked = [
            '/download/downloadaction.do',
            '/misreport/',
            '/faq/',
            '/webboard/',
            '/loginssaction',
            '/loginssoaction',
            'filemanagementwebaction',
            'ipdmanagementwebaction',
            'opdmanagementwebaction',
            'reportvalidatewebaction',
            'รายงานการส่งข้อมูล',
            'รายงานข้อมูลผู้ป่วย',
            'รายงานการตรวจสอบข้อมูล',
        ];
        foreach ($blocked as $b) {
            if (str_contains($hay, $b)) {
                return true;
            }
        }

        // ข้อความเมนูล้วน ๆ
        $menuTexts = ['ดาวน์โหลด', 'download', 'home', 'หน้าหลัก'];
        foreach ($menuTexts as $t) {
            if (mb_strtolower(trim($text)) === $t && ! preg_match('/\.(xls|xlsx|csv|zip)/i', $url)) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeSpreadsheetBinary(string $body): bool
    {
        if ($body === '' || $this->looksLikeHtml($body) || $this->looksLikeValidationErrorPage($body)) {
            return false;
        }

        $start = substr($body, 0, 8);
        // XLSX/ZIP
        if (str_starts_with($start, 'PK')) {
            return true;
        }
        // OLE Compound File (legacy .xls) — ไฟล์จาก InvoiceReportExcelAction
        if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
            return true;
        }
        // CSV ข้อความจริงเท่านั้น (กันไฟล์ .ecd ที่ข้างในมี byte คล้าย comma)
        $probe = substr($body, 0, 400);
        if (! preg_match('/^[\x09\x0A\x0D\x20-\x7E\x80-\xFF]{20,}/', $probe)) {
            return false;
        }
        if (str_starts_with(ltrim($probe), '<')) {
            return false;
        }
        $lines = preg_split('/\r\n|\n|\r/', $probe) ?: [];
        $first = $lines[0] ?? '';

        return substr_count($first, ',') >= 2 || substr_count($first, "\t") >= 2 || substr_count($first, ';') >= 2;
    }

    private function guessDownloadFilename(string $url, string $text): string
    {
        $query = [];
        parse_str(parse_url($url, PHP_URL_QUERY) ?: '', $query);
        foreach (['filename', 'fileName', 'file', 'name', 'attach'] as $key) {
            if (! empty($query[$key])) {
                $name = basename((string) $query[$key]);
                if ($name !== '') {
                    return preg_match('/\.(xls|xlsx|csv|zip)$/i', $name) ? $name : $name.'.xls';
                }
            }
        }

        $pathName = basename(parse_url($url, PHP_URL_PATH) ?: '');
        if ($pathName && preg_match('/\.(xls|xlsx|csv|zip)$/i', $pathName)) {
            return $pathName;
        }

        $fromText = preg_replace('/\s+/', '_', $text) ?: '';
        if ($fromText !== '' && ! in_array($fromText, ['js-download', 'button-download', 'ดาวน์โหลด', 'Download', 'Re-Download'], true)) {
            return preg_match('/\.(xls|xlsx|csv|zip)$/i', $fromText) ? $fromText : $fromText.'.xls';
        }

        return 'rep_'.substr(sha1($url), 0, 10).'.xls';
    }

    private function absolutize(string $href, string $baseUrl): string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, 'javascript:')) {
            return $baseUrl;
        }
        if (Str::startsWith($href, ['http://', 'https://'])) {
            return $href;
        }

        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? 'eclaim.nhso.go.th';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';

        // action="?" ของ e-Claim = อยู่ที่ไฟล์ปัจจุบัน แค่เปลี่ยน query
        if ($href === '?' || str_starts_with($href, '?')) {
            return "{$scheme}://{$host}{$port}{$path}".$href;
        }

        if (str_starts_with($href, '/')) {
            return "{$scheme}://{$host}{$port}{$href}";
        }
        $dir = rtrim(str_replace('\\', '/', dirname($path)), '/');

        return "{$scheme}://{$host}{$port}{$dir}/{$href}";
    }

    private function looksLikeHtml(string $body): bool
    {
        $start = ltrim(substr($body, 0, 200));

        return str_starts_with($start, '<!DOCTYPE') || str_starts_with($start, '<html') || str_starts_with($start, '<HTML');
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function exportCookies(CookieJar $jar): array
    {
        // CookieJar::toArray() คืน array ของ cookie data อยู่แล้ว (ไม่ใช่ SetCookie)
        $exported = $jar->toArray();
        if ($exported === []) {
            return [];
        }
        // รองรับทั้งกรณีได้ SetCookie object หรือ array
        return array_map(static function ($cookie) {
            if ($cookie instanceof SetCookie) {
                return $cookie->toArray();
            }

            return is_array($cookie) ? $cookie : [];
        }, $exported);
    }

    /**
     * @param  list<array<string,mixed>>  $cookies
     */
    private function importCookies(array $cookies): CookieJar
    {
        $jar = new CookieJar();
        foreach ($cookies as $cookie) {
            try {
                $jar->setCookie(new SetCookie($cookie));
            } catch (\Throwable) {
                // skip bad cookie
            }
        }

        return $jar;
    }

    /**
     * @param  array<string,mixed>  $state
     */
    private function storeSession(array $state): void
    {
        Cache::put(
            $this->cacheKey(),
            $state,
            now()->addMinutes((int) config('cgd_eclaim.session_ttl_minutes', 25))
        );

        // ซิงค์ session ที่ผ่านการยืนยันตัวตนแล้วข้าม scheme (cgd <-> lgo <-> ucs)
        if (($state['phase'] ?? '') === 'authenticated' && ! empty($state['cookies'])) {
            $allSchemes = ['cgd', 'lgo', 'ucs'];
            foreach ($allSchemes as $altScheme) {
                if ($altScheme === $this->scheme) {
                    continue;
                }
                $altKey = $this->cacheKey($altScheme);
                $altState = Cache::get($altKey);

                if (! is_array($altState)) {
                    $altState = $state;
                    $altState['pending_excel_links'] = [];
                    $altState['download_done'] = 0;
                    $altState['download_total'] = 0;
                    unset($altState['scanned_summary']);
                    Cache::put($altKey, $altState, now()->addMinutes((int) config('cgd_eclaim.session_ttl_minutes', 25)));
                } else {
                    $altState['cookies'] = $state['cookies'];
                    $altState['phase'] = 'authenticated';
                    Cache::put($altKey, $altState, now()->addMinutes((int) config('cgd_eclaim.session_ttl_minutes', 25)));
                }
            }
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function loadSession(): array
    {
        $state = Cache::get($this->cacheKey());

        // ถ้าไม่มี session ใน scheme ปัจจุบัน ให้ตรวจดู sibling schemes (cgd <-> lgo <-> ucs)
        if (! is_array($state) || empty($state['cookies'])) {
            $allSchemes = ['cgd', 'lgo', 'ucs'];
            foreach ($allSchemes as $altScheme) {
                if ($altScheme === $this->scheme) {
                    continue;
                }
                $altState = Cache::get($this->cacheKey($altScheme));

                if (is_array($altState) && ($altState['phase'] ?? '') === 'authenticated' && ! empty($altState['cookies'])) {
                    $state = $altState;
                    $state['phase'] = 'authenticated';
                    $state['pending_excel_links'] = [];
                    $state['download_done'] = 0;
                    $state['download_total'] = 0;
                    unset($state['scanned_summary']);
                    $this->storeSession($state);

                    return $state;
                }
            }

            throw new RuntimeException('ไม่พบ session การเชื่อมต่อ e-Claim — กรุณาเริ่มเข้าสู่ระบบใหม่');
        }

        return $state;
    }

    /**
     * @param  array<string,mixed>  $state
     * @return array<string,mixed>
     */
    private function publicSession(array $state): array
    {
        $pending = is_array($state['pending_excel_links'] ?? null)
            ? count($state['pending_excel_links'])
            : 0;

        $totpSecret = $state['totp_secret'] ?? $this->configuredTotpSecret();
        $hasTotpSecret = filled($totpSecret);
        $currentOtp = $hasTotpSecret ? Totp::generate($totpSecret) : null;
        $totpRemaining = Totp::timeRemaining();

        $public = [
            'phase' => $state['phase'] ?? 'unknown',
            'year' => $state['year'] ?? null,
            'month' => $state['month'] ?? null,
            'started_at' => $state['started_at'] ?? null,
            'pending_downloads' => $pending,
            'download_done' => (int) ($state['download_done'] ?? 0),
            'download_total' => (int) ($state['download_total'] ?? 0),
            'has_totp_secret' => $hasTotpSecret,
            'current_otp' => $currentOtp,
            'totp_remaining' => $totpRemaining,
        ];

        if (($state['phase'] ?? null) === 'configure_totp') {
            if (! empty($state['totp_secret'])) {
                $public['totp_secret'] = $state['totp_secret'];
            }
            if (! empty($state['totp_qr'])) {
                $public['totp_qr'] = $state['totp_qr'];
            }
        }

        if (isset($state['scanned_summary'])) {
            $public['scan_summary'] = $state['scanned_summary'];
        }

        return $public;
    }

    private function cacheKey(?string $scheme = null): string
    {
        $s = $scheme ?? $this->scheme;
        return 'cgd_eclaim_nhso_session_'.$s.'_'.(Auth::id() ?: 'guest');
    }
}
