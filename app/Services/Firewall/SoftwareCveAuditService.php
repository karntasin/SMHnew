<?php

namespace App\Services\Firewall;

use App\Models\FortigateResourceSnapshot;
use Throwable;

/**
 * Software, dependency, and FortiOS CVE/version auditor inspired by CybersRMUTL/security-audit-toolkit.
 * Operates strictly read-only on local lockfiles, PHP runtime, and FortiGate snapshots.
 */
class SoftwareCveAuditService
{
    /**
     * Run read-only version and CVE advisory checks.
     *
     * @return list<array<string, mixed>>
     */
    public function scan(): array
    {
        $findings = [];

        $findings = array_merge(
            $findings,
            $this->scanPhpRuntime(),
            $this->scanComposerLock(),
            $this->scanNpmDependencies(),
            $this->scanFortiOsSnapshot(),
        );

        return $findings;
    }

    /**
     * Collect compact software inventory summary for UI & reports.
     *
     * @return array<string, mixed>
     */
    public function inventorySummary(): array
    {
        $composer = $this->readComposerPackages();
        $npm = $this->readNpmPackages();
        $forti = null;

        try {
            $snap = FortigateResourceSnapshot::query()->orderByDesc('checked_at')->first();
            if ($snap) {
                $forti = [
                    'hostname' => $snap->hostname,
                    'model' => $snap->model,
                    'version' => $snap->version,
                    'checked_at' => $snap->checked_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i'),
                ];
            }
        } catch (Throwable) {
            // Ignore if DB unavailable
        }

        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => $composer['laravel/framework'] ?? null,
            'dompdf_version' => $composer['dompdf/dompdf'] ?? null,
            'inertia_version' => $composer['inertiajs/inertia-laravel'] ?? null,
            'react_version' => $npm['react'] ?? null,
            'vite_version' => $npm['vite'] ?? null,
            'axios_version' => $npm['axios'] ?? null,
            'alpine_version' => $npm['alpinejs'] ?? null,
            'fortigate' => $forti,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function scanPhpRuntime(): array
    {
        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            return [[
                'fingerprint' => 'cve:runtime:php_eol_version',
                'source' => 'cve_audit',
                'verdict' => 'confirmed',
                'severity' => 'high',
                'attack_class' => 'supply_chain_cve',
                'cvss_score' => 7.5,
                'cve_ids' => ['PHP-EOL-ADVISORY'],
                'title' => 'PHP Runtime ต่ำกว่า 8.2 (เวอร์ชันปัจจุบัน '.PHP_VERSION.')',
                'description' => 'PHP รุ่นต่ำกว่า 8.2 สิ้นสุดระยะ Active/Security Support แล้ว เสี่ยงต่อช่องโหว่ระดับ Runtime ที่ไม่ได้รับแพตช์',
                'root_cause' => 'สภาพแวดล้อมประมวลผลใช้ PHP เวอร์ชันเก่า',
                'trust_boundary' => 'Web Request → PHP Interpreter → Hospital Web App',
                'affected_surface' => 'PHP '.PHP_VERSION,
                'webapp_remediation' => [
                    'summary_th' => 'ใช้ PHP 8.2+ ใน XAMPP/Apache Production และอัปเดตแพตช์ความปลอดภัยสม่ำเสมอ',
                    'target_files' => ['composer.json'],
                    'steps_th' => ['ตรวจสอบ phpinfo/Apache module ว่าใช้ PHP 8.2.x+ ตรงกับ composer.json'],
                ],
            ]];
        }

        return [];
    }

    /** @return list<array<string, mixed>> */
    private function scanComposerLock(): array
    {
        $packages = $this->readComposerPackages();
        if ($packages === []) {
            return [];
        }

        $findings = [];
        $rules = [
            'dompdf/dompdf' => [
                'min_safe' => '3.0.1',
                'severity' => 'medium',
                'cvss' => 6.1,
                'cves' => ['CVE-2024-28115'],
                'title_th' => 'dompdf/dompdf เวอร์ชันเก่ากว่า 3.0.1 (ปัจจุบัน %s)',
                'desc_th' => 'DomPDF รุ่นก่อน 3.0.1 มีคำแนะนำแพตช์ด้าน chroot/URI handling ระหว่างเรนเดอร์ HTML เป็น PDF',
            ],
            'phpoffice/phpspreadsheet' => [
                'min_safe' => '2.3.5',
                'severity' => 'medium',
                'cvss' => 6.5,
                'cves' => ['CVE-2024-45047', 'CVE-2024-47873'],
                'title_th' => 'phpoffice/phpspreadsheet ควรตรวจเวอร์ชันเทียบแพตช์ (ปัจจุบัน %s)',
                'desc_th' => 'หากใช้เวอร์ชันเก่ากว่าแพตช์ล่าสุดอาจมีจุดอ่อนด้าน XSS/XXE เมื่อเปิดอ่านไฟล์ Excel ที่มาจากภายนอก',
            ],
            'laravel/framework' => [
                'min_safe' => '12.0.0',
                'severity' => 'medium',
                'cvss' => 5.9,
                'cves' => ['LARAVEL-SECURITY-ADVISORY'],
                'title_th' => 'laravel/framework เวอร์ชัน %s — ควรตรวจ Security Patch ประจำรอบ',
                'desc_th' => 'ตรวจให้แน่ใจว่า Laravel Framework อยู่ในรุ่นย่อยล่าสุดของสาย 12.x',
            ],
        ];

        foreach ($rules as $pkg => $rule) {
            $ver = $packages[$pkg] ?? null;
            if (! $ver) {
                continue;
            }
            $cleanVer = ltrim($ver, 'vV');
            if ($pkg === 'phpoffice/phpspreadsheet' && version_compare($cleanVer, '5.0.0', '>=')) {
                continue;
            }
            if (version_compare($cleanVer, $rule['min_safe'], '<')) {
                $findings[] = [
                    'fingerprint' => 'cve:composer:'.str_replace('/', '_', $pkg),
                    'source' => 'cve_audit',
                    'verdict' => 'needs_validation',
                    'severity' => null,
                    'attack_class' => 'supply_chain_cve',
                    'cvss_score' => $rule['cvss'],
                    'cve_ids' => $rule['cves'],
                    'title' => sprintf($rule['title_th'], $ver),
                    'description' => $rule['desc_th'].' (เวอร์ชันใน composer.lock: '.$ver.')',
                    'root_cause' => 'Dependency ใน composer.lock มีเวอร์ชันต่ำกว่าเกณฑ์แนะนำ '.$rule['min_safe'],
                    'trust_boundary' => 'Untrusted Input / File → Third-Party Library ('.$pkg.')',
                    'affected_surface' => 'composer.lock ('.$pkg.' '.$ver.')',
                    'trace' => [
                        ['kind' => 'sink', 'file' => 'composer.lock', 'line' => 1, 'scope' => $pkg, 'description' => 'Installed '.$ver],
                    ],
                    'webapp_remediation' => [
                        'summary_th' => "อัปเดต {$pkg} เป็นรุ่นที่แพตช์แล้ว (>= {$rule['min_safe']}) ในสภาพแวดล้อมทดสอบก่อนนำขึ้น Production",
                        'target_files' => ['composer.json', 'composer.lock'],
                        'steps_th' => [
                            "ตรวจสอบ changelog ของ {$pkg} เพื่อกัน breaking change",
                            "รัน composer update {$pkg} ในเครื่องทดสอบแล้วรัน PHPUnit ครบชุด",
                        ],
                        'code_snippet' => "composer update {$pkg} --with-dependencies",
                    ],
                ];
            }
        }

        return $findings;
    }

    /** @return list<array<string, mixed>> */
    private function scanNpmDependencies(): array
    {
        $npm = $this->readNpmPackages();
        if ($npm === []) {
            return [];
        }

        $findings = [];
        $vite = $npm['vite'] ?? null;
        if ($vite && version_compare(ltrim($vite, 'vV^~'), '6.0.9', '<')) {
            $findings[] = [
                'fingerprint' => 'cve:npm:vite_advisory',
                'source' => 'cve_audit',
                'verdict' => 'needs_validation',
                'severity' => null,
                'attack_class' => 'supply_chain_cve',
                'cvss_score' => 5.3,
                'cve_ids' => ['CVE-2025-24010'],
                'title' => 'Vite เวอร์ชัน '.$vite.' — มีคำแนะนำแพตช์ dev server (>= 6.0.9)',
                'description' => 'ช่องโหว่มีผลเฉพาะขณะเปิด vite dev server (`npm run dev`) หาก Production ใช้ไฟล์ build (`public/build`) จะไม่ได้รับผลกระทบโดยตรง',
                'root_cause' => 'package-lock.json ใช้ Vite รุ่นต่ำกว่า 6.0.9',
                'trust_boundary' => 'Dev Server Request → Vite FS Serving',
                'affected_surface' => 'package-lock.json (vite '.$vite.')',
                'webapp_remediation' => [
                    'summary_th' => 'Production ใช้ public/build จึงไม่กระทบผู้ใช้จริง แต่ควรอัปเดต Vite >= 6.0.9 สำหรับเครื่องพัฒนา',
                    'target_files' => ['package.json', 'package-lock.json'],
                    'steps_th' => ['รัน npm update vite && npm run build ในรอบบำรุงรักษา'],
                    'code_snippet' => 'npm update vite && npm run build',
                ],
            ];
        }

        return $findings;
    }

    /** @return list<array<string, mixed>> */
    private function scanFortiOsSnapshot(): array
    {
        try {
            $snap = FortigateResourceSnapshot::query()->orderByDesc('checked_at')->first();
        } catch (Throwable) {
            return [];
        }

        if (! $snap || empty($snap->version)) {
            return [];
        }

        $rawVer = (string) $snap->version;
        if (! preg_match('/(\d+\.\d+\.\d+)/', $rawVer, $m)) {
            return [];
        }

        $ver = $m[1];
        $needsPatch = false;
        $recommended = '7.4.7+';

        if (version_compare($ver, '7.0.0', '>=') && version_compare($ver, '7.2.0', '<')) {
            $needsPatch = version_compare($ver, '7.0.17', '<');
            $recommended = '7.0.17+ (หรือ 7.4.7+)';
        } elseif (version_compare($ver, '7.2.0', '>=') && version_compare($ver, '7.4.0', '<')) {
            $needsPatch = version_compare($ver, '7.2.10', '<');
            $recommended = '7.2.10+ (หรือ 7.4.7+)';
        } elseif (version_compare($ver, '7.4.0', '>=') && version_compare($ver, '7.6.0', '<')) {
            $needsPatch = version_compare($ver, '7.4.7', '<');
            $recommended = '7.4.7+';
        }

        if (! $needsPatch) {
            return [];
        }

        return [[
            'fingerprint' => 'cve:fortios:firmware_advisory_'.$ver,
            'source' => 'cve_audit',
            'verdict' => 'needs_validation',
            'severity' => null,
            'attack_class' => 'supply_chain_cve',
            'cvss_score' => 8.6,
            'cve_ids' => ['FG-IR-24-423', 'CVE-2024-47575'],
            'title' => 'FortiGate Firmware รุ่น '.$rawVer.' ('.($snap->model ?? 'F100').') ควรตรวจเทียบ Patch ล่าสุดของสายรุ่น',
            'description' => 'จาก Snapshot ล่าสุด FortiGate ใช้ FortiOS '.$rawVer.' ควรตรวจสอบกับ Fortinet PSIRT Advisory และปิดพอร์ต Management/FGFM/SSL-VPN จาก WAN ที่ไม่จำเป็น',
            'root_cause' => 'เวอร์ชัน FortiOS ต่ำกว่ารุ่น Patch แนะนำ '.$recommended,
            'trust_boundary' => 'External WAN → FortiGate Management / SSL-VPN / FGFM',
            'affected_surface' => ($snap->hostname ?? 'FortiGate').' ('.$rawVer.')',
            'trace' => [
                ['kind' => 'entrypoint', 'file' => 'fortigate_resource_snapshots', 'line' => 1, 'scope' => 'FortiOS', 'description' => 'Detected version '.$rawVer],
            ],
            'webapp_remediation' => [
                'summary_th' => 'ไม่กระทบ Web App โดยตรง ให้ตรวจสอบ Trusted Host + ปิด HTTP/HTTPS Management บน WAN ของ FortiGate และวางแผนอัปเกรดเป็น '.$recommended,
                'target_files' => ['config/fortigate.php'],
                'steps_th' => [
                    'Backup Configuration ของ FortiGate ก่อนดำเนินการ',
                    'ตรวจสอบว่า Trusted Host บน Admin Account จำกัดเฉพาะ IP IT ภายในเท่านั้น',
                    'วางแผนอัปเกรด Firmware เป็น '.$recommended.' นอกเวลาทำการ',
                ],
                'code_snippet' => null,
            ],
        ]];
    }

    /** @return array<string, string> */
    private function readComposerPackages(): array
    {
        $path = base_path('composer.lock');
        if (! is_file($path)) {
            return [];
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json)) {
            return [];
        }

        $map = [];
        foreach (['packages', 'packages-dev'] as $section) {
            foreach ((array) ($json[$section] ?? []) as $pkg) {
                if (is_array($pkg) && ! empty($pkg['name']) && ! empty($pkg['version'])) {
                    $map[(string) $pkg['name']] = (string) $pkg['version'];
                }
            }
        }

        return $map;
    }

    /** @return array<string, string> */
    private function readNpmPackages(): array
    {
        $lockPath = base_path('package-lock.json');
        $map = [];

        if (is_file($lockPath)) {
            $json = json_decode((string) file_get_contents($lockPath), true);
            if (is_array($json) && ! empty($json['packages']) && is_array($json['packages'])) {
                foreach ($json['packages'] as $key => $info) {
                    if (! is_array($info) || empty($info['version'])) {
                        continue;
                    }
                    $name = preg_replace('/^.*node_modules\//', '', (string) $key);
                    if ($name !== '' && $name !== $key) {
                        $map[$name] = (string) $info['version'];
                    }
                }
            }
        }

        if ($map === [] && is_file(base_path('package.json'))) {
            $pkg = json_decode((string) file_get_contents(base_path('package.json')), true);
            if (is_array($pkg)) {
                foreach (['dependencies', 'devDependencies'] as $sec) {
                    foreach ((array) ($pkg[$sec] ?? []) as $k => $v) {
                        $map[(string) $k] = (string) $v;
                    }
                }
            }
        }

        return $map;
    }
}
