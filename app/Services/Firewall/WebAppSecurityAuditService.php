<?php

namespace App\Services\Firewall;

use App\Models\FirewallSecurityAuditFinding;
use App\Models\FirewallSecurityAuditRun;
use App\Models\FortigateSecurityLog;
use App\Services\FshhChat\FshhChatSyncService;
use App\Services\Security\SecurityMonitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Throwable;

/**
 * Defensive, read-only security posture scanner, FortiGate log correlator,
 * and Cloudflare security-audit-skill findings importer.
 */
class WebAppSecurityAuditService
{
    public function __construct(
        protected readonly CloudflareAuditCatalog $catalog,
        protected readonly SecurityAuditRuleGenerator $ruleGenerator,
        protected readonly FshhChatSyncService $chat,
        protected readonly SoftwareCveAuditService $cveAudit,
        protected readonly SecurityMonitor $monitor,
    ) {}

    /**
     * Run a full read-only self-scan combining Web App posture checks and FortiGate log intelligence.
     */
    public function runFullSelfScan(?int $userId = null, string $channel = 'web', bool $notify = false): FirewallSecurityAuditRun
    {
        $startedAt = now();
        $candidates = array_merge(
            $this->scanWebAppPosture(),
            $this->cveAudit->scan(),
            $this->scanFortiGateThreats(),
        );

        $run = $this->persistRun(
            mode: 'hybrid',
            profile: 'standard',
            channel: $channel,
            sourceRef: $this->detectSourceRef(),
            userId: $userId,
            startedAt: $startedAt,
            candidates: $candidates,
        );

        if ($notify) {
            $this->notifyRunToChat($run, false);
        }

        return $run;
    }

    /**
     * Import and validate a JSON string conforming to cloudflare/security-audit-skill report-schema.json.
     */
    public function importCloudflareFindings(
        string $rawJson,
        ?int $userId = null,
        string $channel = 'web',
        ?string $sourceRef = null,
        bool $notify = false,
    ): FirewallSecurityAuditRun {
        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new InvalidArgumentException('ไฟล์ JSON ต้องเป็น Array ของรายการผลตรวจตามรูปแบบ report-schema.json');
        }
        if (count($decoded) > 1000) {
            throw new InvalidArgumentException('จำนวนรายการใน findings.json เกิน 1,000 รายการ');
        }

        $startedAt = now();
        $candidates = [];

        foreach ($decoded as $idx => $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException('รายการลำดับที่ '.($idx + 1).' ไม่ใช่ Object');
            }
            $verdict = (string) ($item['verdict'] ?? '');
            if (! in_array($verdict, ['confirmed', 'needs_validation', 'rejected'], true)) {
                throw new InvalidArgumentException('รายการลำดับที่ '.($idx + 1).' มีค่า verdict ไม่ถูกต้อง (ต้องเป็น confirmed, needs_validation หรือ rejected)');
            }

            $fingerprint = trim((string) ($item['fingerprint'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            $description = trim((string) ($item['description'] ?? ''));
            if ($fingerprint === '' || $title === '' || $description === '') {
                throw new InvalidArgumentException('รายการลำดับที่ '.($idx + 1).' ขาด fingerprint, title หรือ description');
            }

            $severity = null;
            if ($verdict === 'confirmed') {
                $rawSev = $item['severity'] ?? null;
                $sevVal = is_array($rawSev) ? ($rawSev['overall'] ?? null) : $rawSev;
                if (is_string($sevVal) && in_array($sevVal, ['critical', 'high', 'medium', 'low', 'informational'], true)) {
                    $severity = $sevVal;
                } else {
                    $severity = 'medium';
                }
            }

            $trace = is_array($item['trace'] ?? null) ? $item['trace'] : [];
            $evidence = is_array($item['evidence'] ?? null) ? $item['evidence'] : [];
            $conditions = is_array($item['conditions'] ?? null) ? $item['conditions'] : [];

            $surface = null;
            if (! empty($trace[0]['file'])) {
                $surface = (string) $trace[0]['file'].(! empty($trace[0]['line']) ? ':'.$trace[0]['line'] : '');
            }

            $rootCause = (string) ($item['root_cause'] ?? $item['claimed_root_cause'] ?? $item['reason'] ?? '');
            if ($verdict === 'needs_validation' && ! empty($item['blockers']) && is_array($item['blockers'])) {
                $rootCause = trim($rootCause."\nสิ่งที่ต้องตรวจสอบเพิ่ม: ".implode('; ', array_map(
                    fn ($b) => is_array($b) ? (string) ($b['description'] ?? json_encode($b, JSON_UNESCAPED_UNICODE)) : (string) $b,
                    $item['blockers']
                )));
            }

            $candidates[] = [
                'fingerprint' => mb_substr($fingerprint, 0, 191),
                'source' => 'cloudflare_skill',
                'verdict' => $verdict,
                'severity' => $severity,
                'attack_class' => (string) ($item['attack_class'] ?? 'cloudflare_skill'),
                'title' => mb_substr($title, 0, 255),
                'description' => $description,
                'root_cause' => $rootCause !== '' ? $rootCause : null,
                'trust_boundary' => (string) ($item['intended_behavior'] ?? 'ตามขอบเขตความน่าเชื่อถือในรายงาน Cloudflare Audit'),
                'affected_surface' => $surface,
                'trace' => $trace,
                'evidence' => $evidence,
                'conditions' => $conditions,
                'raw_remediation' => $item['remediation'] ?? $item['validation_plan'] ?? null,
            ];
        }

        $run = $this->persistRun(
            mode: 'imported',
            profile: 'standard',
            channel: $channel,
            sourceRef: $sourceRef ?? 'findings.json',
            userId: $userId,
            startedAt: $startedAt,
            candidates: $candidates,
        );

        if ($notify) {
            $this->notifyRunToChat($run, false);
        }

        return $run;
    }

    /**
     * Safely list findings.json files under ~/security-audit-skill/<repo>/run-<N>/findings.json.
     *
     * @return list<array{relative_path:string,repo:string,run_name:string,size_bytes:int,updated_at:string}>
     */
    public function listLocalSkillOutputs(): array
    {
        $baseDir = $this->resolveLocalOutputBaseDir();
        if ($baseDir === null || ! is_dir($baseDir)) {
            return [];
        }

        $baseReal = realpath($baseDir);
        if ($baseReal === false) {
            return [];
        }

        $items = [];
        $repos = @scandir($baseReal) ?: [];
        foreach ($repos as $repo) {
            if ($repo === '.' || $repo === '..' || ! preg_match('/^[A-Za-z0-9._-]+$/', $repo)) {
                continue;
            }
            $repoPath = $baseReal.DIRECTORY_SEPARATOR.$repo;
            if (is_link($repoPath) || ! is_dir($repoPath)) {
                continue;
            }
            $runs = @scandir($repoPath) ?: [];
            foreach ($runs as $runDir) {
                if (! preg_match('/^run-\d+$/', $runDir)) {
                    continue;
                }
                $runPath = $repoPath.DIRECTORY_SEPARATOR.$runDir;
                if (is_link($runPath) || ! is_dir($runPath)) {
                    continue;
                }
                $file = $runPath.DIRECTORY_SEPARATOR.'findings.json';
                if (is_link($file) || ! is_file($file)) {
                    continue;
                }
                $fileReal = realpath($file);
                if ($fileReal === false || ! str_starts_with($fileReal, $baseReal.DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $items[] = [
                    'relative_path' => $repo.'/'.$runDir.'/findings.json',
                    'repo' => $repo,
                    'run_name' => $runDir,
                    'size_bytes' => (int) filesize($fileReal),
                    'updated_at' => date('Y-m-d H:i:s', (int) filemtime($fileReal)),
                ];
            }
        }

        usort($items, fn ($a, $b) => strcmp($b['updated_at'], $a['updated_at']));

        return array_slice($items, 0, 20);
    }

    public function importFromLocalSkillOutput(string $relativePath, ?int $userId = null): FirewallSecurityAuditRun
    {
        $normalized = str_replace('\\', '/', trim($relativePath));
        if (! preg_match('/^[A-Za-z0-9._-]+\/run-\d+\/findings\.json$/', $normalized)) {
            throw new InvalidArgumentException('รูปแบบ path ของไฟล์ผลลัพธ์ Skill ไม่ถูกต้อง');
        }

        $baseDir = $this->resolveLocalOutputBaseDir();
        if ($baseDir === null) {
            throw new InvalidArgumentException('ไม่พบโฟลเดอร์ ~/security-audit-skill บนเครื่องนี้');
        }

        $baseReal = realpath($baseDir);
        $targetPath = $baseReal ? realpath($baseReal.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalized)) : false;
        if (! $baseReal || ! $targetPath || ! str_starts_with($targetPath, $baseReal.DIRECTORY_SEPARATOR) || is_link($targetPath) || ! is_file($targetPath)) {
            throw new InvalidArgumentException('ไม่พบไฟล์ findings.json ที่เลือก');
        }
        if (filesize($targetPath) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('ไฟล์ findings.json มีขนาดใหญ่เกิน 5 MB');
        }

        $raw = file_get_contents($targetPath);
        if ($raw === false) {
            throw new InvalidArgumentException('ไม่สามารถอ่านไฟล์ findings.json ได้');
        }

        return $this->importCloudflareFindings(
            rawJson: $raw,
            userId: $userId,
            channel: 'skill_bridge',
            sourceRef: $normalized,
            notify: false,
        );
    }

    /**
     * Send an audit summary card to S-Chat IT Department.
     */
    public function notifyRunToChat(FirewallSecurityAuditRun $run, bool $force = true): bool
    {
        $summary = is_array($run->summary) ? $run->summary : [];
        $critical = (int) ($summary['critical'] ?? 0);
        $high = (int) ($summary['high'] ?? 0);
        $medium = (int) ($summary['medium'] ?? 0);
        $needsVal = (int) ($summary['needs_validation'] ?? 0);

        if (! $force && ($critical + $high) === 0) {
            return false;
        }

        try {
            $this->chat->notifyCard(
                $this->chat->itDepartment(),
                '🛡️ สรุปผลการตรวจสอบความปลอดภัย (Security Audit #'.$run->id.')',
                [
                    'ช่องทาง / โหมด' => $run->triggered_channel.' / '.$run->mode,
                    'วิกฤต (Critical)' => (string) $critical,
                    'สูง (High)' => (string) $high,
                    'ปานกลาง (Medium)' => (string) $medium,
                    'รอตรวจสอบเพิ่ม' => (string) $needsVal,
                    'ดูรายละเอียดและกฎแก้ไข' => url('/firewall/security-audit?run_id='.$run->id),
                    'เวลา' => now('Asia/Bangkok')->format('d/m/Y H:i:s'),
                ],
                $critical > 0 ? '#DC2626' : ($high > 0 ? '#EA580C' : '#0EA5E9'),
                $critical > 0 ? 'วิกฤต' : ($high > 0 ? 'สูง' : 'สรุปผล'),
            );

            return true;
        } catch (Throwable $e) {
            Log::warning('SecurityAudit S-Chat notify failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Build payload for Inertia page Firewall/SecurityAudit.
     *
     * @return array<string, mixed>
     */
    public function dashboardData(?int $runId = null): array
    {
        $runs = FirewallSecurityAuditRun::query()
            ->with('triggeredByUser:id,name')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (FirewallSecurityAuditRun $r) => [
                'id' => $r->id,
                'mode' => $r->mode,
                'profile' => $r->profile,
                'status' => $r->status,
                'triggered_channel' => $r->triggered_channel,
                'source_ref' => $r->source_ref,
                'summary' => $r->summary ?? [],
                'triggered_by' => $r->triggeredByUser?->name ?? 'ระบบอัตโนมัติ',
                'started_at' => $r->started_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i:s'),
                'finished_at' => $r->finished_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i:s'),
            ])
            ->values()
            ->all();

        $activeRun = $runId
            ? FirewallSecurityAuditRun::query()->find($runId)
            : FirewallSecurityAuditRun::query()->orderByDesc('id')->first();

        $findings = [];
        if ($activeRun) {
            $findings = $activeRun->findings()
                ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 WHEN 'low' THEN 4 WHEN 'informational' THEN 5 ELSE 6 END")
                ->orderBy('id')
                ->get()
                ->map(fn (FirewallSecurityAuditFinding $f) => [
                    'id' => $f->id,
                    'fingerprint' => $f->fingerprint,
                    'source' => $f->source,
                    'verdict' => $f->verdict,
                    'severity' => $f->severity,
                    'attack_class' => $f->attack_class,
                    'title' => $f->title,
                    'description' => $f->description,
                    'root_cause' => $f->root_cause,
                    'trust_boundary' => $f->trust_boundary,
                    'affected_surface' => $f->affected_surface,
                    'trace' => $f->trace ?? [],
                    'evidence' => $f->evidence ?? [],
                    'conditions' => $f->conditions ?? [],
                    'fortigate_rules' => $f->fortigate_rules ?? [],
                    'webapp_remediation' => $this->ruleGenerator->ensureImpactMetadata(
                        $f,
                        is_array($f->webapp_remediation) ? $f->webapp_remediation : []
                    ),
                    'ioc_candidates' => $f->ioc_candidates ?? [],
                    'remediation_status' => $f->remediation_status,
                    'resolved_at' => $f->resolved_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i'),
                    'resolution_note' => $f->resolution_note,
                ])
                ->values()
                ->all();
        }

        return [
            'activeRun' => $activeRun ? [
                'id' => $activeRun->id,
                'mode' => $activeRun->mode,
                'profile' => $activeRun->profile,
                'status' => $activeRun->status,
                'triggered_channel' => $activeRun->triggered_channel,
                'source_ref' => $activeRun->source_ref,
                'summary' => $activeRun->summary ?? [],
                'finished_at' => $activeRun->finished_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i:s'),
            ] : null,
            'findings' => $findings,
            'runs' => $runs,
            'localSkillOutputs' => $this->listLocalSkillOutputs(),
            'catalog' => [
                'skill' => $this->catalog->skillInfo(),
                'phases' => $this->catalog->phases(),
                'severities' => $this->catalog->severities(),
                'attack_classes' => $this->catalog->attackClasses(),
                'prompts' => $this->catalog->promptTemplates(),
                'channels' => $this->catalog->channelsInfo(),
            ],
            'webhookConfigured' => (string) config('fortigate.audit.ingest_token', '') !== '',
            'behavioralRadar' => $this->monitor->behavioralRadarSummary(),
            'dynamicFeedIps' => $this->monitor->dynamicBlocklistIps(),
            'softwareInventory' => $this->cveAudit->inventorySummary(),
            'externalFeedTokenConfigured' => (string) config('security_monitor.external_feed_token', '') !== '',
        ];
    }

    /**
     * Quick summary for Dashboard widget.
     *
     * @return array{has_run:bool,run_id:?int,finished_at:?string,open_critical_high:int,open_total:int}
     */
    public function latestDashboardSummary(): array
    {
        $latest = FirewallSecurityAuditRun::query()->orderByDesc('id')->first();
        if (! $latest) {
            return [
                'has_run' => false,
                'run_id' => null,
                'finished_at' => null,
                'open_critical_high' => 0,
                'open_total' => 0,
            ];
        }

        $openFindings = $latest->findings()
            ->whereIn('remediation_status', ['open', 'in_progress'])
            ->get(['severity']);

        return [
            'has_run' => true,
            'run_id' => $latest->id,
            'finished_at' => $latest->finished_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i'),
            'open_critical_high' => $openFindings->whereIn('severity', ['critical', 'high'])->count(),
            'open_total' => $openFindings->count(),
        ];
    }

    /**
     * Safe read-only checks on Laravel configuration, routes, middleware, and public directory.
     *
     * @return list<array<string, mixed>>
     */
    private function scanWebAppPosture(): array
    {
        $findings = [];

        // 1. Check unauthenticated /dev/* routes using actual compiled Laravel router middleware
        $unprotectedDevRoutes = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $uri = ltrim($route->uri(), '/');
            if (! str_starts_with($uri, 'dev/')) {
                continue;
            }
            $middlewares = $route->gatherMiddleware();
            $protected = false;
            foreach ($middlewares as $mw) {
                $mwStr = (string) $mw;
                if (str_contains($mwStr, 'RestrictDevRouteAccess') || $mwStr === 'auth' || str_starts_with($mwStr, 'auth:')) {
                    $protected = true;
                    break;
                }
            }
            if (! $protected) {
                $unprotectedDevRoutes[] = '/'.$uri;
            }
        }
        $unprotectedDevRoutes = array_values(array_unique($unprotectedDevRoutes));
        if ($unprotectedDevRoutes !== []) {
            $findings[] = [
                'fingerprint' => 'webapp:routes/web.php:unauthenticated_dev_routes',
                'source' => 'self_scan',
                'verdict' => 'confirmed',
                'severity' => 'high',
                'attack_class' => 'access_control',
                'title' => 'พบเส้นทางสำหรับพัฒนา/รัน Migration (/dev/*) เปิดให้เรียกใช้โดยไม่ผ่าน auth ('.count($unprotectedDevRoutes).' จุด)',
                'description' => 'ในไฟล์ routes/web.php มีเส้นทางกลุ่ม /dev/* ที่วางอยู่นอกกลุ่ม middleware ป้องกัน ทำให้หากเครื่องเว็บเข้าถึงได้จากเครือข่ายกว้าง ผู้ใช้ที่ยังไม่ล็อกอินอาจสั่งรัน migrate หรือล้าง cache ได้',
                'root_cause' => 'เส้นทาง /dev/* ถูกประกาศไว้เพื่อแก้ข้อจำกัด PHP CLI บน Windows แต่ไม่ได้จำกัดสิทธิ์ด้วย auth / RestrictDevRouteAccess middleware',
                'trust_boundary' => 'ผู้ใช้งานภายนอก/ไม่ล็อกอิน → Laravel Router (/dev/*) → Artisan Migrate / DB Schema / Cache',
                'affected_surface' => implode(', ', array_slice($unprotectedDevRoutes, 0, 5)),
                'trace' => [
                    ['kind' => 'entrypoint', 'file' => 'routes/web.php', 'line' => 1, 'scope' => 'web', 'description' => $unprotectedDevRoutes[0]],
                    ['kind' => 'sink', 'file' => 'routes/web.php', 'line' => 1, 'scope' => 'Artisan::call', 'description' => 'รันคำสั่ง migrate / config:cache / seed ผ่าน HTTP'],
                ],
                'evidence' => array_map(fn ($u) => [
                    'file' => 'routes/web.php',
                    'line' => 1,
                    'description' => $u.' (ไม่มี RestrictDevRouteAccess / auth)',
                ], array_slice($unprotectedDevRoutes, 0, 6)),
                'webapp_remediation' => [
                    'summary_th' => 'ครอบ route /dev/* ด้วย RestrictDevRouteAccess หรือ auth + role:Super Admin',
                    'target_files' => ['routes/web.php'],
                    'steps_th' => [
                        'ครอบ /dev/* ด้วย Route::middleware([RestrictDevRouteAccess::class])',
                    ],
                    'code_snippet' => "Route::middleware([\\App\\Http\\Middleware\\RestrictDevRouteAccess::class])->group(function () {\n    // /dev/* routes\n});",
                ],
            ];
        }

        // 2. Check SecurityHeaders CSP
        $headersPath = app_path('Http/Middleware/SecurityHeaders.php');
        if (is_file($headersPath)) {
            $headersContent = (string) file_get_contents($headersPath);
            $hasUnsafeEval = str_contains($headersContent, "'unsafe-eval'");
            $hasUnsafeInline = str_contains($headersContent, "'unsafe-inline'");
            if ($hasUnsafeEval || $hasUnsafeInline) {
                $findings[] = [
                    'fingerprint' => 'webapp:SecurityHeaders.php:permissive_csp_script_src',
                    'source' => 'self_scan',
                    'verdict' => 'needs_validation',
                    'severity' => null,
                    'attack_class' => 'client_side',
                    'title' => 'นโยบาย Content-Security-Policy (CSP) ยังอนุญาต script-src unsafe-inline / unsafe-eval',
                    'description' => 'Middleware SecurityHeaders เปิดสิทธิ์ script-src แบบ unsafe-inline และ unsafe-eval เพื่อรองรับสคริปต์บางหน้า (เช่น Alpine.js / inline script) ซึ่งช่วยลดประสิทธิภาพการป้องกัน XSS หากมีจุดหลุดในอนาคต',
                    'root_cause' => 'CSP script-src กำหนดค่าเปิดกว้างเกินจำเป็น ทำให้ต้องตรวจสอบว่าหน้า Blade (/tv) หรือ React ยังพึ่งพา eval/inline อยู่หรือไม่ก่อนลดสิทธิ์',
                    'trust_boundary' => 'HTML Response → Browser Script Execution (CSP Boundary)',
                    'affected_surface' => 'app/Http/Middleware/SecurityHeaders.php:29',
                    'trace' => [
                        ['kind' => 'sink', 'file' => 'app/Http/Middleware/SecurityHeaders.php', 'line' => 29, 'scope' => 'SecurityHeaders::handle', 'description' => 'ตั้งค่า Header Content-Security-Policy'],
                    ],
                    'evidence' => [
                        ['file' => 'app/Http/Middleware/SecurityHeaders.php', 'line' => 29, 'description' => "พบ 'unsafe-inline' / 'unsafe-eval' ใน script-src"],
                    ],
                    'webapp_remediation' => [
                        'summary_th' => 'ทยอยเปลี่ยนมาใช้ CSP Nonce หรือ Alpine CSP build เพื่อนำ unsafe-eval และ unsafe-inline ออกจาก script-src',
                        'target_files' => ['app/Http/Middleware/SecurityHeaders.php'],
                        'steps_th' => [
                            'ตรวจสอบหน้า Blade (/tv) ว่าใช้ expression ที่ต้องใช้ unsafe-eval หรือไม่',
                            'ใช้ Vite nonce helper (Vite::useCspNonce()) แล้วแทนที่ unsafe-inline ด้วย nonce',
                        ],
                        'code_snippet' => "// ตัวอย่างการลดสิทธิ์เมื่อถอด eval สำเร็จ\n\"script-src 'self' 'nonce-'.Vite::cspNonce().' https:'\"",
                    ],
                ];
            }
        }

        // 3. Check FortiGate SSL verification
        if (config('fortigate.enabled', true) && ! config('fortigate.verify_ssl', false)) {
            $findings[] = [
                'fingerprint' => 'webapp:config/fortigate.php:verify_ssl_disabled',
                'source' => 'self_scan',
                'verdict' => 'needs_validation',
                'severity' => null,
                'attack_class' => 'crypto_secrets',
                'title' => 'การเชื่อมต่อ FortiGate REST API ปิดการตรวจสอบใบรับรอง SSL (verify_ssl = false)',
                'description' => 'FortiGateClient ข้ามการตรวจ TLS Certificate ของเครื่อง FortiGate (withoutVerifying) หากเชื่อมต่อผ่านเครือข่ายที่ไม่มีการแยก VLAN จัดการ อาจเสี่ยงต่อการดักฟัง Token ระดับ LAN',
                'root_cause' => 'ค่าเริ่มต้น FORTIGATE_VERIFY_SSL=false เพื่อรองรับ Self-Signed Certificate ของ FortiGate',
                'trust_boundary' => 'Web App Server → LAN/Management VLAN → FortiGate HTTPS API',
                'affected_surface' => 'config/fortigate.php:16 / app/Services/FortiGate/FortiGateClient.php:64',
                'trace' => [
                    ['kind' => 'entrypoint', 'file' => 'config/fortigate.php', 'line' => 16, 'scope' => 'verify_ssl', 'description' => 'FORTIGATE_VERIFY_SSL=false'],
                    ['kind' => 'sink', 'file' => 'app/Services/FortiGate/FortiGateClient.php', 'line' => 65, 'scope' => 'withoutVerifying', 'description' => 'ส่ง Bearer API Token โดยไม่ตรวจใบรับรอง'],
                ],
                'evidence' => [
                    ['file' => 'app/Services/FortiGate/FortiGateClient.php', 'line' => 64, 'description' => 'เรียก withoutVerifying() เมื่อ verify_ssl เป็น false'],
                ],
                'webapp_remediation' => [
                    'summary_th' => 'นำ CA Certificate ของ FortiGate มาติดตั้งใน Trust Store หรือตั้ง FORTIGATE_VERIFY_SSL=true พร้อมแยก Management VLAN',
                    'target_files' => ['.env', 'config/fortigate.php'],
                    'steps_th' => [
                        'Export Fortinet CA / Management Cert จาก FortiGate',
                        'ตั้ง FORTIGATE_VERIFY_SSL=true ใน .env แล้วเรียก /dev/config-cache (หรือ config:cache)',
                    ],
                    'code_snippet' => "FORTIGATE_VERIFY_SSL=true",
                ],
            ];
        }

        // 4. Check app.debug enabled
        if (config('app.debug', false) && config('app.env') === 'production') {
            $findings[] = [
                'fingerprint' => 'webapp:env:app_debug_true_in_production',
                'source' => 'self_scan',
                'verdict' => 'confirmed',
                'severity' => 'high',
                'attack_class' => 'obvious_exposures',
                'title' => 'เปิด APP_DEBUG=true ในสภาพแวดล้อม Production',
                'description' => 'เมื่อเกิด Error จะมีโอกาสเปิดเผย Stack Trace, ชื่อตาราง, เส้นทางไฟล์ หรือค่าตัวแปรระบบต่อผู้ใช้งานภายนอก',
                'root_cause' => 'ตั้งค่า APP_DEBUG=true ค้างไว้ใน .env ขณะ APP_ENV=production',
                'trust_boundary' => 'Unhandled Exception → HTTP Error Response → ผู้ใช้งาน',
                'affected_surface' => '.env (APP_DEBUG=true)',
                'trace' => [
                    ['kind' => 'sink', 'file' => 'config/app.php', 'line' => 1, 'scope' => 'app.debug', 'description' => 'แสดง Stack Trace เต็มรูปแบบเมื่อเกิดข้อผิดพลาด'],
                ],
                'evidence' => [
                    ['file' => '.env', 'line' => 1, 'description' => 'APP_ENV=production และ APP_DEBUG=true'],
                ],
                'webapp_remediation' => [
                    'summary_th' => 'ปิด APP_DEBUG=false ในไฟล์ .env และรีเฟรช config cache ทันที',
                    'target_files' => ['.env'],
                    'steps_th' => [
                        'แก้ APP_DEBUG=false ใน .env',
                        'รีเฟรช config cache เพื่อให้ Apache โหลดค่าใหม่',
                    ],
                    'code_snippet' => "APP_DEBUG=false",
                ],
            ];
        }

        // 5. Check bootstrap/app.php CSRF exceptions & trustProxies('*')
        $bootstrapPath = base_path('bootstrap/app.php');
        if (is_file($bootstrapPath)) {
            $bootContent = (string) file_get_contents($bootstrapPath);
            if (str_contains($bootContent, "trustProxies(at: '*')")) {
                $findings[] = [
                    'fingerprint' => 'webapp:bootstrap/app.php:trust_all_proxies',
                    'source' => 'self_scan',
                    'verdict' => 'needs_validation',
                    'severity' => null,
                    'attack_class' => 'web_auth',
                    'title' => "ตั้งค่า trustProxies(at: '*') ยอมรับ X-Forwarded-* จากทุก Proxy",
                    'description' => 'การเชื่อถือ Proxy ทุก IP ทำให้หาก Client สามารถเชื่อมต่อเข้า Apache ได้โดยตรงโดยไม่ผ่าน Reverse Proxy/Cloudflare อาจปลอมแปลง X-Forwarded-For เพื่อหลบเลี่ยงการนับ Rate Limit ของ SecurityMonitor ได้',
                    'root_cause' => 'trustProxies ยอมรับทุก IP แทนที่จะระบุเฉพาะ IP ของ Reverse Proxy / Load Balancer ของโรงพยาบาล',
                    'trust_boundary' => 'Client HTTP Header (X-Forwarded-For) → Laravel Request::ip() → SecurityMonitor',
                    'affected_surface' => 'bootstrap/app.php:26',
                    'trace' => [
                        ['kind' => 'entrypoint', 'file' => 'bootstrap/app.php', 'line' => 26, 'scope' => 'trustProxies', 'description' => "middleware->trustProxies(at: '*')"],
                    ],
                    'evidence' => [
                        ['file' => 'bootstrap/app.php', 'line' => 26, 'description' => "trustProxies(at: '*')"],
                    ],
                    'webapp_remediation' => [
                        'summary_th' => 'จำกัด trustProxies เฉพาะ IP ของ Reverse Proxy / Cloudflare Tunnel / FortiGate ที่ใช้งานจริง',
                        'target_files' => ['bootstrap/app.php'],
                        'steps_th' => [
                            'ตรวจสอบ IP ของ Reverse Proxy หรือ Apache Front-end ที่ส่งคำขอเข้ามา',
                            'เปลี่ยน trustProxies(at: [\'127.0.0.1\', \'<PROXY_IP>\'])',
                        ],
                        'code_snippet' => "\$middleware->trustProxies(at: ['127.0.0.1', '192.168.1.x']);",
                    ],
                ];
            }

            if (str_contains($bootContent, 'validateCsrfTokens(except:')) {
                $tunnelTokenGap = (string) config('services.im_agent.report_token', '') === ''
                    || ! (bool) config('services.im_agent.require_token', false);
                $findings[] = [
                    'fingerprint' => 'webapp:bootstrap/app.php:csrf_exceptions_review',
                    'source' => 'self_scan',
                    'verdict' => 'needs_validation',
                    'severity' => null,
                    'attack_class' => 'web_auth',
                    'title' => 'มีเส้นทางที่ยกเว้นการตรวจ CSRF Token (validateCsrfTokens except)',
                    'description' => 'ใน bootstrap/app.php มีการยกเว้น CSRF ให้กับ line/webhook, organization-chat/api, api/im/agent/*, api/hosxp/*, api/firewall/security-audit/ingest, settings/vn-script/view/*/ack สำหรับระบบเชื่อมต่อภายนอก/Tunnel จึงต้องทบทวนการตรวจ Token และ Cloudflare WAF ให้ครบถ้วน'
                        .($tunnelTokenGap ? ' (แนะนำตั้ง IM_AGENT_REPORT_TOKEN และ HOSXP_VN_API_TOKEN แบบ Soft-Rollout ก่อนเปิดบังคับใช้)' : ''),
                    'root_cause' => 'เส้นทาง Webhook, HOSxP Pascal Script และ Windows Agent จำเป็นต้องยกเว้น CSRF เพื่อรองรับการเรียกผ่าน Cloudflare Tunnel และเครื่องลูกข่าย',
                    'trust_boundary' => 'Cloudflare Tunnel / External Request → CSRF Bypass → Rate Limit & Token Check',
                    'affected_surface' => 'bootstrap/app.php:34-41',
                    'trace' => [
                        ['kind' => 'entrypoint', 'file' => 'bootstrap/app.php', 'line' => 34, 'scope' => 'validateCsrfTokens', 'description' => 'รายการ CSRF except สำหรับ Webhook/API'],
                    ],
                    'evidence' => [
                        ['file' => 'bootstrap/app.php', 'line' => 34, 'description' => 'validateCsrfTokens(except: [...])'],
                    ],
                    'webapp_remediation' => [
                        'summary_th' => 'คง CSRF except ที่จำเป็นไว้แล้วป้องกันด้วย Dual-Mode Token Rollout + Rate Limit + Cloudflare WAF Rule โดยไม่ทำให้เครื่องเดิมหลุด',
                        'target_files' => ['bootstrap/app.php', 'config/services.php', 'app/Http/Controllers/Im/AgentController.php'],
                        'steps_th' => [
                            'ตั้งค่า IM_AGENT_REPORT_TOKEN และ HOSXP_VN_API_TOKEN ใน .env (เริ่มจาก REQUIRE_TOKEN=false เพื่อไม่กระทบเครื่องที่ติดตั้งไปแล้ว)',
                            'ตั้ง Cloudflare WAF Custom Rule สำหรับ /api/hosxp/* และ /api/im/agent/* ให้จำกัดเฉพาะ TH/IP สาขา + Rate Limiting',
                            'เมื่อเครื่องลูกข่ายอัปเดต Script ครบแล้วค่อยเปลี่ยน REQUIRE_TOKEN=true ใน .env',
                        ],
                        'code_snippet' => "IM_AGENT_REPORT_TOKEN=<random_secret>\nIM_AGENT_REQUIRE_TOKEN=false\nHOSXP_VN_API_TOKEN=<random_secret>\nHOSXP_VN_REQUIRE_TOKEN=false",
                    ],
                ];
            }
        }

        // 6. Check stray debug files in public/
        $suspiciousPublicNames = ['phpinfo.php', 'info.php', 'test.php', 'debug.php', 'adminer.php', '.env'];
        $foundPublic = [];
        foreach ($suspiciousPublicNames as $name) {
            if (is_file(public_path($name))) {
                $foundPublic[] = 'public/'.$name;
            }
        }
        if ($foundPublic !== []) {
            $findings[] = [
                'fingerprint' => 'webapp:public:stray_debug_files',
                'source' => 'self_scan',
                'verdict' => 'confirmed',
                'severity' => 'high',
                'attack_class' => 'obvious_exposures',
                'title' => 'พบไฟล์ดีบักหรือไฟล์ชั่วคราวในโฟลเดอร์ public/ ('.implode(', ', $foundPublic).')',
                'description' => 'ไฟล์ในโฟลเดอร์ public/ สามารถถูกเรียกผ่านเบราว์เซอร์ได้โดยตรง อาจเปิดเผยข้อมูลระบบหรือการตั้งค่า PHP/Environment',
                'root_cause' => 'มีไฟล์ทดสอบหรือไฟล์ต้องห้ามค้างอยู่ใน public/',
                'trust_boundary' => 'Internet / LAN → Apache DocumentRoot (public/) → ไฟล์ดีบัก',
                'affected_surface' => implode(', ', $foundPublic),
                'trace' => [
                    ['kind' => 'sink', 'file' => $foundPublic[0], 'line' => 1, 'scope' => 'public', 'description' => 'เปิดให้เข้าถึงตรงผ่าน HTTP'],
                ],
                'evidence' => array_map(fn ($f) => ['file' => $f, 'line' => 1, 'description' => 'พบไฟล์ใน public/'], $foundPublic),
                'webapp_remediation' => [
                    'summary_th' => 'ลบไฟล์ดีบัก/ไฟล์ชั่วคราวออกจากโฟลเดอร์ public/ ทันที',
                    'target_files' => $foundPublic,
                    'steps_th' => ['ลบไฟล์ '.implode(', ', $foundPublic).' ออกจากเซิร์ฟเวอร์ทันที'],
                    'code_snippet' => null,
                ],
            ];
        }

        // 7. Check Session Cookie Secure flag
        if (! config('session.secure')) {
            $findings[] = [
                'fingerprint' => 'webapp:config/session.php:secure_cookie_not_forced',
                'source' => 'self_scan',
                'verdict' => 'needs_validation',
                'severity' => null,
                'attack_class' => 'web_auth',
                'title' => 'SESSION_SECURE_COOKIE ยังไม่ได้บังคับเป็น true',
                'description' => 'หากระบบเปิดใช้งานผ่าน HTTPS ทั้งหมดแล้ว ควรบังคับ Secure Cookie เพื่อไม่ให้เบราว์เซอร์ส่ง Session Cookie ผ่าน HTTP ธรรมดา',
                'root_cause' => 'การตั้งค่า session.secure ยังเป็น null/false เพื่อรองรับการเข้าใช้งานภายในผ่าน HTTP',
                'trust_boundary' => 'Browser Cookie Storage → Transport Layer (HTTP/HTTPS)',
                'affected_surface' => 'config/session.php (SESSION_SECURE_COOKIE)',
                'trace' => [
                    ['kind' => 'sink', 'file' => 'config/session.php', 'line' => 1, 'scope' => 'session.secure', 'description' => 'Cookie flag Secure'],
                ],
                'evidence' => [
                    ['file' => 'config/session.php', 'line' => 1, 'description' => 'session.secure = '.var_export(config('session.secure'), true)],
                ],
                'webapp_remediation' => [
                    'summary_th' => 'ตั้ง SESSION_SECURE_COOKIE=true ใน .env เมื่อใช้งานผ่าน HTTPS เต็มรูปแบบแล้ว',
                    'target_files' => ['.env', 'config/session.php'],
                    'steps_th' => ['ตั้ง SESSION_SECURE_COOKIE=true และ SESSION_SAME_SITE=lax ใน .env (หลังยืนยันว่าทุกจุดเข้าผ่าน HTTPS)'],
                    'code_snippet' => "SESSION_SECURE_COOKIE=true\nSESSION_SAME_SITE=lax",
                ],
            ];
        }

        // 8. Check AI endpoints rate limiting & error leakage (AI-AND-LLM.md)
        $aiFiles = [
            'app/Http/Controllers/AdminDocumentController.php',
            'app/Http/Controllers/Document/DocumentController.php',
        ];
        $aiRawLeakFiles = [];
        foreach ($aiFiles as $rel) {
            $full = base_path($rel);
            if (! is_file($full)) {
                continue;
            }
            $content = (string) file_get_contents($full);
            if (str_contains($content, 'gemini_error.txt') || str_contains($content, "'. \$response->body()") || str_contains($content, ". \$response->body()")) {
                $aiRawLeakFiles[] = $rel;
            }
        }

        $aiRouteMissingThrottle = collect(Route::getRoutes()->getRoutes())
            ->contains(function ($route): bool {
                if (! str_contains($route->uri(), 'summarize-ai')) {
                    return false;
                }

                return ! collect($route->gatherMiddleware())->contains(fn ($m) => str_starts_with((string) $m, 'throttle:'));
            });

        if ($aiRawLeakFiles !== [] || $aiRouteMissingThrottle) {
            $findings[] = [
                'fingerprint' => 'webapp:ai:raw_error_and_quota_exposure',
                'source' => 'self_scan',
                'verdict' => 'confirmed',
                'severity' => 'medium',
                'attack_class' => 'ai_llm',
                'cvss_score' => 5.3,
                'title' => 'AI Endpoint (AdminDocumentController / DocumentController) ส่งออก raw Gemini response body หรือยังไม่มี Rate Limit เฉพาะ',
                'description' => 'พบความเสี่ยงบนเส้นทาง AI สรุปเอกสาร: '
                    .($aiRawLeakFiles !== [] ? 'มีการเขียนไฟล์ storage/logs/gemini_error.txt หรือส่ง raw response กลับใน '.implode(', ', $aiRawLeakFiles).' ' : '')
                    .($aiRouteMissingThrottle ? 'และยังไม่กำหนด throttle Middleware เฉพาะทางบนเส้นทาง /documents/summarize-ai' : ''),
                'root_cause' => 'AI controller จัดการ error ดิบหรือยังไม่กำหนด throttle Middleware ป้องกันการใช้โควต้า API เกินพิกัด',
                'trust_boundary' => 'Authenticated Session → AI Summarizer Endpoint → Paid Gemini API / Log File',
                'affected_surface' => implode(', ', $aiRawLeakFiles !== [] ? $aiRawLeakFiles : ['routes/web.php (/documents/summarize-ai)']),
                'trace' => [
                    ['kind' => 'entrypoint', 'file' => 'routes/web.php', 'line' => 415, 'scope' => 'documents.summarizeAi', 'description' => 'รับไฟล์เอกสารส่งประมวลผล AI'],
                    ['kind' => 'sink', 'file' => $aiRawLeakFiles[0] ?? 'app/Http/Controllers/Document/DocumentController.php', 'line' => 555, 'scope' => 'summarizeAi', 'description' => 'เรียก Gemini API โดยไม่มี throttle หรือมี raw error sink'],
                ],
                'evidence' => [
                    ['file' => $aiRawLeakFiles[0] ?? 'routes/web.php', 'line' => 415, 'description' => 'ตรวจสอบ throttle Middleware และ log handling บน AI endpoint'],
                ],
                'webapp_remediation' => [
                    'summary_th' => 'ซ่อนรายละเอียด error ดิบจาก Gemini ไว้ใน Laravel Log และเพิ่ม throttle:15,1 ให้เส้นทาง AI เพื่อป้องกันการใช้โควต้าเกินพิกัด',
                    'target_files' => ['app/Http/Controllers/AdminDocumentController.php', 'app/Http/Controllers/Document/DocumentController.php', 'routes/web.php'],
                    'steps_th' => [
                        'เปลี่ยนจากส่ง $response->body() หรือเขียน gemini_error.txt เป็น Log::warning พร้อม status code แล้วส่งข้อความมาตรฐานภาษาไทย',
                        'เพิ่ม ->middleware(\'throttle:15,1\') บน route /documents/summarize-ai',
                    ],
                    'code_snippet' => "Log::warning('Gemini summarize failed', ['status' => \$response->status()]);\nreturn response()->json(['error' => 'ไม่สามารถประมวลผลเอกสารด้วย AI ได้ในขณะนี้'], 502);",
                ],
            ];
        }

        return $findings;
    }

    /**
     * Correlate recent FortiGate security logs and Threat Intel hits into actionable audit findings.
     *
     * @return list<array<string, mixed>>
     */
    private function scanFortiGateThreats(): array
    {
        $findings = [];
        $since = now()->subDays(7);
        $ignoreIps = config('fortigate.ignore_ips', []);

        try {
            // 1. Top aggressive source IPs (threats / TI hits)
            $topAttackers = FortigateSecurityLog::query()
                ->where('logged_at', '>=', $since)
                ->where(function ($q) {
                    $q->where('is_threat', true)->orWhere('is_ti_hit', true);
                })
                ->when($ignoreIps !== [], fn ($q) => $q->whereNotIn('srcip', $ignoreIps))
                ->whereNotNull('srcip')
                ->where('srcip', '!=', '')
                ->select('srcip', DB::raw('COUNT(*) as total'), DB::raw('MAX(device_name) as device_name'), DB::raw('MAX(ti_threat_type) as ti_threat_type'))
                ->groupBy('srcip')
                ->havingRaw('COUNT(*) >= 3')
                ->orderByDesc('total')
                ->limit(5)
                ->get();

            if ($topAttackers->isNotEmpty()) {
                $iocs = [];
                $descParts = [];
                foreach ($topAttackers as $row) {
                    $ip = (string) $row->srcip;
                    $descParts[] = "{$ip} ({$row->total} ครั้ง".($row->device_name ? ", {$row->device_name}" : '').')';
                    $iocs[] = [
                        'type' => 'ip',
                        'value' => $ip,
                        'threat_type' => (string) ($row->ti_threat_type ?: 'fortigate-repeat-threat'),
                    ];
                }

                $findings[] = [
                    'fingerprint' => 'fortigate:logs:repeat_threat_sources_7d',
                    'source' => 'fortigate_log',
                    'verdict' => 'confirmed',
                    'severity' => 'high',
                    'attack_class' => 'access_control',
                    'title' => 'พบ IP ต้นทางก่อเหตุภัยคุกคาม/Threat Intel ซ้ำใน 7 วันล่าสุด ('.count($topAttackers).' IP)',
                    'description' => 'ระบบเฝ้าระวัง FortiGate ตรวจพบ IP ที่มีเหตุการณ์ Virus/IPS/TI Hit ตั้งแต่ 3 ครั้งขึ้นไปใน 7 วัน: '.implode(', ', $descParts),
                    'root_cause' => 'มีเครื่องหรือ IP ภายนอกพยายามเชื่อมต่อ/โจมตีผ่าน FortiGate ซ้ำอย่างต่อเนื่อง',
                    'trust_boundary' => 'External / Internal Host → FortiGate Firewall → Hospital Network / Web App',
                    'affected_surface' => implode(', ', array_column($iocs, 'value')),
                    'trace' => [
                        ['kind' => 'entrypoint', 'file' => 'fortigate_security_logs', 'line' => 1, 'scope' => 'syslog/poll', 'description' => 'ตรวจพบเหตุการณ์ซ้ำจาก FortiGate Log'],
                    ],
                    'evidence' => [
                        ['file' => 'app/Services/FortiGate/FortiGateMonitorService.php', 'line' => 240, 'description' => 'สรุปเหตุการณ์ 7 วัน: '.implode('; ', $descParts)],
                    ],
                    'ioc_candidates' => $iocs,
                    'webapp_remediation' => [
                        'summary_th' => 'กดเพิ่ม IP เหล่านี้เข้า Threat Intel Blacklist หรือวางกฎ Deny Policy บน FortiGate และตรวจเครื่องภายในหากเป็น Private IP',
                        'target_files' => ['app/Services/ThreatIntel/ThreatIntelSyncService.php'],
                        'steps_th' => [
                            'หากเป็น IP ภายนอก ให้กดปุ่ม "เพิ่มเข้า Threat Intel Blacklist" และนำ FortiOS CLI Rule ไปบล็อกบน FortiGate',
                            'หากเป็น IP ภายในโรงพยาบาล ให้ตรวจสอบเครื่องต้นทางด้วย Antivirus / EDR ทันที',
                        ],
                        'code_snippet' => null,
                    ],
                ];
            }

            // 2. Risky port probes in last 7 days
            $riskyPorts = FortigateSecurityLog::query()
                ->where('logged_at', '>=', $since)
                ->where('is_risky_port', true)
                ->when($ignoreIps !== [], fn ($q) => $q->whereNotIn('srcip', $ignoreIps))
                ->whereNotNull('dst_port')
                ->select('dst_port', DB::raw('COUNT(*) as total'))
                ->groupBy('dst_port')
                ->orderByDesc('total')
                ->limit(5)
                ->get();

            if ($riskyPorts->isNotEmpty()) {
                $portSummary = $riskyPorts->map(fn ($r) => "Port {$r->dst_port} ({$r->total} ครั้ง)")->implode(', ');
                $findings[] = [
                    'fingerprint' => 'fortigate:logs:risky_ports_activity_7d',
                    'source' => 'fortigate_log',
                    'verdict' => 'confirmed',
                    'severity' => 'medium',
                    'attack_class' => 'resource_exhaustion',
                    'title' => 'ตรวจพบการเชื่อมต่อพอร์ตเสี่ยง (Risky Ports) ผ่าน FortiGate ใน 7 วันล่าสุด',
                    'description' => 'พบความพยายามเชื่อมต่อพอร์ตเฝ้าระวัง (เช่น RDP/SMB/Telnet/SSH/DB): '.$portSummary,
                    'root_cause' => 'มีการสแกนพอร์ตจากภายนอกหรือมีเครื่องภายในพยายามเปิดการเชื่อมต่อไปยังพอร์ตที่ไม่ควรเปิดผ่าน WAN',
                    'trust_boundary' => 'Network Peer → FortiGate Port Policy → Internal Hosts',
                    'affected_surface' => $portSummary,
                    'trace' => [
                        ['kind' => 'entrypoint', 'file' => 'fortigate_security_logs', 'line' => 1, 'scope' => 'is_risky_port', 'description' => $portSummary],
                    ],
                    'evidence' => [
                        ['file' => 'config/threat_intel.php', 'line' => 116, 'description' => 'รายการพอร์ตเสี่ยง: '.$portSummary],
                    ],
                    'webapp_remediation' => [
                        'summary_th' => 'ตรวจสอบ FortiGate Firewall Policy ให้ปิดพอร์ตจัดการ (22, 23, 445, 3389, 3306) จากฝั่ง WAN และเปิด DoS Policy',
                        'target_files' => ['config/threat_intel.php'],
                        'steps_th' => [
                            'ตรวจสอบ Policy บน FortiGate ว่าไม่มีการเปิด Port Forward พอร์ตเสี่ยงออกอินเทอร์เน็ต',
                            'เปิด DoS Policy สำหรับ tcp_port_scan ตามสคริปต์ FortiGate CLI ด้านข้าง',
                        ],
                        'code_snippet' => null,
                    ],
                ];
            }
        } catch (Throwable $e) {
            Log::warning('SecurityAudit FortiGate log scan skipped: '.$e->getMessage());
        }

        return $findings;
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     */
    private function persistRun(
        string $mode,
        string $profile,
        string $channel,
        ?string $sourceRef,
        ?int $userId,
        \Carbon\CarbonInterface $startedAt,
        array $candidates,
    ): FirewallSecurityAuditRun {
        $enriched = array_map(fn (array $item) => $this->ruleGenerator->enrichFinding($item), $candidates);

        $summary = [
            'total' => count($enriched),
            'confirmed' => 0,
            'needs_validation' => 0,
            'rejected' => 0,
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'informational' => 0,
        ];

        foreach ($enriched as $item) {
            $verdict = (string) ($item['verdict'] ?? 'confirmed');
            if (isset($summary[$verdict])) {
                $summary[$verdict]++;
            }
            $sev = $item['severity'] ?? null;
            if (is_string($sev) && isset($summary[$sev])) {
                $summary[$sev]++;
            }
        }

        return DB::transaction(function () use ($mode, $profile, $channel, $sourceRef, $userId, $startedAt, $enriched, $summary) {
            $run = FirewallSecurityAuditRun::create([
                'mode' => $mode,
                'profile' => $profile,
                'status' => 'completed',
                'triggered_channel' => $channel,
                'source_ref' => $sourceRef,
                'summary' => $summary,
                'triggered_by' => $userId,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            foreach ($enriched as $item) {
                FirewallSecurityAuditFinding::create([
                    'run_id' => $run->id,
                    'fingerprint' => (string) $item['fingerprint'],
                    'source' => (string) ($item['source'] ?? 'self_scan'),
                    'verdict' => (string) ($item['verdict'] ?? 'confirmed'),
                    'severity' => $item['severity'] ?? null,
                    'attack_class' => $item['attack_class'] ?? null,
                    'title' => (string) $item['title'],
                    'description' => (string) $item['description'],
                    'root_cause' => $item['root_cause'] ?? null,
                    'trust_boundary' => $item['trust_boundary'] ?? null,
                    'affected_surface' => $item['affected_surface'] ?? null,
                    'trace' => $item['trace'] ?? [],
                    'evidence' => $item['evidence'] ?? [],
                    'conditions' => $item['conditions'] ?? [],
                    'fortigate_rules' => $item['fortigate_rules'] ?? [],
                    'webapp_remediation' => $item['webapp_remediation'] ?? [],
                    'ioc_candidates' => $item['ioc_candidates'] ?? [],
                    'remediation_status' => 'open',
                ]);
            }

            return $run->fresh(['findings']);
        });
    }

    private function resolveLocalOutputBaseDir(): ?string
    {
        $configured = config('fortigate.audit.local_skill_output_dir');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $candidate = $this->catalog->userHomeDirectory().DIRECTORY_SEPARATOR.'security-audit-skill';

        return is_dir($candidate) ? $candidate : null;
    }

    private function detectSourceRef(): string
    {
        $headFile = base_path('.git/HEAD');
        if (! is_file($headFile)) {
            return 'local-workspace';
        }
        $head = trim((string) @file_get_contents($headFile));
        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $refFile = base_path('.git/'.str_replace('/', DIRECTORY_SEPARATOR, $ref));
            $sha = is_file($refFile) ? substr(trim((string) @file_get_contents($refFile)), 0, 12) : '';

            return $ref.($sha !== '' ? ' @ '.$sha : '');
        }

        return $head !== '' ? substr($head, 0, 12) : 'local-workspace';
    }
}
