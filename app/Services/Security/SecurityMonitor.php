<?php

namespace App\Services\Security;

use App\Models\ThreatIntelIndicator;
use App\Services\FshhChat\FshhChatSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SecurityMonitor
{
    public function __construct(
        protected readonly FshhChatSyncService $chat,
    ) {}

    public function recordFailedLogin(string $email, string $ip): void
    {
        $this->hit('failed_login', $ip, [
            'อีเมล' => $this->redactEmail($email),
            'IP' => $ip,
        ], (int) config('security_monitor.failed_logins', 8), 'ความพยายามเข้าสู่ระบบล้มเหลวหลายครั้ง');
    }

    public function recordForbidden(string $ip, string $path, ?int $userId = null): void
    {
        $this->hit('forbidden', $ip, [
            'ผู้ใช้' => $userId ? '#'.$userId : 'guest',
            'เส้นทาง' => mb_substr($path, 0, 200),
            'IP' => $ip,
        ], (int) config('security_monitor.forbidden', 20), 'มีการเข้าถึงหน้าที่ไม่มีสิทธิ์ซ้ำๆ');
    }

    public function recordExport(string $ip, string $path, ?int $userId = null): void
    {
        $this->hit('export', $ip.'|'.($userId ?? 'guest'), [
            'ผู้ใช้' => $userId ? '#'.$userId : 'guest',
            'เส้นทาง' => mb_substr($path, 0, 200),
            'IP' => $ip,
        ], (int) config('security_monitor.exports', 8), 'มีการส่งออกข้อมูลถี่ผิดปกติ');
    }

    public function recordPatientLookup(string $ip, ?int $userId = null): void
    {
        $this->hit('patient_lookup', $ip.'|'.($userId ?? 'guest'), [
            'ผู้ใช้' => $userId ? '#'.$userId : 'guest',
            'IP' => $ip,
        ], (int) config('security_monitor.patient_lookups', 40), 'มีการค้นหาผู้ป่วยถี่ผิดปกติ');
    }

    public function recordSuspiciousRequest(string $ip, string $path, string $reason, ?int $userId = null): void
    {
        $this->hit('suspicious', $ip, [
            'เหตุผล' => $reason,
            'ผู้ใช้' => $userId ? '#'.$userId : 'guest',
            'เส้นทาง' => mb_substr($path, 0, 200),
            'IP' => $ip,
        ], (int) config('security_monitor.suspicious_payloads', 3), 'ตรวจพบคำขอที่น่าสงสัย');

        $signal = str_contains(strtolower($reason), 'obfuscated') ? 'obfuscated_payload' : 'suspicious_payload';
        $this->recordBehavioralSignal($ip, $signal, [
            'path' => mb_substr($path, 0, 180),
            'reason' => $reason,
        ], $userId);
    }

    /**
     * Track per-IP behavioral anomaly signals (AI-speed probing, 404/422 bursts, canary traps).
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordBehavioralSignal(string $ip, string $signal, array $meta = [], ?int $userId = null): int
    {
        if (! config('security_monitor.enabled', true) || ! config('security_monitor.behavioral.enabled', true)) {
            return 0;
        }

        $ip = trim($ip);
        if ($ip === '' || $this->isWhitelistedIp($ip)) {
            return 0;
        }

        $defaultWeights = [
            'canary_hit' => 60,
            'obfuscated_payload' => 35,
            'suspicious_payload' => 30,
            'forbidden_burst' => 25,
            'not_found_burst' => 20,
            'validation_probe' => 20,
        ];
        $weights = array_merge($defaultWeights, (array) config('security_monitor.behavioral.weights', []));
        $weight = (int) ($weights[$signal] ?? 15);
        $window = max(1, (int) config('security_monitor.behavioral.window_minutes', 10));
        $key = 'security_monitor:risk:'.sha1($ip);

        $state = Cache::get($key, [
            'ip' => $ip,
            'score' => 0,
            'signals' => [],
            'last_path' => null,
            'last_seen_at' => null,
            'quarantined' => false,
        ]);

        $state['score'] = min(100, (int) ($state['score'] ?? 0) + $weight);
        $state['signals'][$signal] = (int) ($state['signals'][$signal] ?? 0) + 1;
        $state['last_path'] = (string) ($meta['path'] ?? $state['last_path'] ?? '');
        $state['last_reason'] = (string) ($meta['reason'] ?? $signal);
        $state['user_id'] = $userId ?? ($state['user_id'] ?? null);
        $state['last_seen_at'] = now('Asia/Bangkok')->format('d/m/Y H:i:s');

        $quarantineThreshold = max(20, (int) config('security_monitor.behavioral.quarantine_score_threshold', 80));
        $alertThreshold = max(10, (int) config('security_monitor.behavioral.alert_score_threshold', 50));

        $isPublicIp = (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if ($state['score'] >= $quarantineThreshold && $isPublicIp) {
            $state['quarantined'] = true;
            $this->addToDynamicQuarantineFeed($ip);
        }

        Cache::put($key, $state, now()->addMinutes($window));
        $this->updateRadarIndex($ip, $state);

        if ($state['score'] >= $alertThreshold) {
            $cooldownKey = 'security_monitor:behavior_alert:'.sha1($ip);
            $cooldown = max(5, (int) config('security_monitor.alert_cooldown_minutes', 30));
            if (Cache::add($cooldownKey, 1, now()->addMinutes($cooldown))) {
                $fields = [
                    'IP ต้นทาง' => $ip,
                    'Risk Score' => $state['score'].'/100',
                    'พฤติกรรมล่าสุด' => $signal.' — '.($state['last_reason'] ?? ''),
                    'เส้นทางล่าสุด' => mb_substr((string) ($state['last_path'] ?? '-'), 0, 160),
                    'กักกันใน Threat Feed' => ! empty($state['quarantined']) ? 'ใช่ (รอ FortiGate ดึงอัตโนมัติ)' : 'เฝ้าระวัง',
                    'เวลา' => $state['last_seen_at'],
                ];
                Log::warning('SecurityMonitor Behavioral AI-Defense Alert', $fields);

                if (config('security_monitor.notify_chat', true)) {
                    try {
                        $this->chat->notifyCard(
                            $this->chat->itDepartment(),
                            '🤖 แจ้งเตือนพฤติกรรมสแกน/เจาะระบบ (Behavioral Risk '.$state['score'].'/100)',
                            $fields,
                            $state['score'] >= $quarantineThreshold ? '#DC2626' : '#EA580C',
                            $state['score'] >= $quarantineThreshold ? 'วิกฤต' : 'สูง',
                        );
                    } catch (Throwable $e) {
                        Log::warning('Behavioral alert chat notify failed: '.$e->getMessage());
                    }
                }
            }
        }

        return (int) $state['score'];
    }

    /**
     * Detect machine-speed 404 / 422 probing across distinct paths.
     */
    public function trackResponseAnomaly(string $ip, int $statusCode, string $path, ?int $userId = null): void
    {
        if (! config('security_monitor.enabled', true) || ! config('security_monitor.behavioral.enabled', true)) {
            return;
        }
        $ip = trim($ip);
        if ($ip === '' || $this->isWhitelistedIp($ip)) {
            return;
        }

        $normPath = mb_substr(strtolower(trim($path, '/')), 0, 140);

        if ($statusCode === 404) {
            $k = 'security_monitor:404paths:'.sha1($ip);
            $paths = Cache::get($k, []);
            $paths[$normPath] = true;
            Cache::put($k, array_slice($paths, -50, null, true), now()->addMinutes(5));

            $threshold = max(5, (int) config('security_monitor.behavioral.not_found_burst_threshold', 12));
            if (count($paths) >= $threshold) {
                Cache::forget($k);
                $this->recordBehavioralSignal($ip, 'not_found_burst', [
                    'path' => $normPath,
                    'reason' => "สุ่มเรียก path ไม่พบ {$threshold}+ เส้นทางใน 5 นาที (พฤติกรรมคล้าย AI/Scanner)",
                ], $userId);
            }
        } elseif ($statusCode === 422) {
            $k = 'security_monitor:422hits:'.sha1($ip);
            $count = (int) Cache::get($k, 0) + 1;
            Cache::put($k, $count, now()->addMinutes(5));

            $threshold = max(5, (int) config('security_monitor.behavioral.validation_burst_threshold', 15));
            if ($count >= $threshold) {
                Cache::forget($k);
                $this->recordBehavioralSignal($ip, 'validation_probe', [
                    'path' => $normPath,
                    'reason' => "ส่งข้อมูลผิดรูปแบบ (422) {$count} ครั้งใน 5 นาที",
                ], $userId);
            }
        }
    }

    /**
     * Return top recent behavioral risk entries for Firewall Security Audit Radar.
     *
     * @return list<array<string, mixed>>
     */
    public function behavioralRadarSummary(): array
    {
        $index = Cache::get('security_monitor:risk_index', []);
        if (! is_array($index)) {
            return [];
        }

        $window = max(1, (int) config('security_monitor.behavioral.window_minutes', 10));
        $items = [];
        foreach ($index as $ip => $meta) {
            $fresh = Cache::get('security_monitor:risk:'.sha1((string) $ip));
            if (is_array($fresh)) {
                $items[] = $fresh;
            }
        }

        usort($items, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        return array_slice($items, 0, 25);
    }

    /**
     * Return active external-feed IP blocklist for FortiGate Fabric Connector Threat Feed.
     *
     * @return list<string>
     */
    public function dynamicBlocklistIps(): array
    {
        $ips = [];
        $quarantined = Cache::get('security_monitor:dynamic_block_ips', []);
        $nowTs = time();
        if (is_array($quarantined)) {
            foreach ($quarantined as $ip => $expiresAt) {
                if ((int) $expiresAt > $nowTs && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $ips[(string) $ip] = true;
                }
            }
        }

        try {
            ThreatIntelIndicator::query()
                ->where('is_active', true)
                ->where('indicator_type', 'ip')
                ->whereIn('feed', ['custom', 'thai'])
                ->limit(5000)
                ->pluck('value')
                ->each(function (string $val) use (&$ips) {
                    $val = trim($val);
                    if (filter_var($val, FILTER_VALIDATE_IP)) {
                        $ips[$val] = true;
                    }
                });
        } catch (Throwable) {
            // Keep cache-only list if DB unavailable
        }

        return array_keys($ips);
    }

    public function clearIpRisk(string $ip): void
    {
        $ip = trim($ip);
        Cache::forget('security_monitor:risk:'.sha1($ip));
        Cache::forget('security_monitor:404paths:'.sha1($ip));
        Cache::forget('security_monitor:422hits:'.sha1($ip));

        $index = Cache::get('security_monitor:risk_index', []);
        if (is_array($index) && isset($index[$ip])) {
            unset($index[$ip]);
            Cache::put('security_monitor:risk_index', $index, now()->addHours(2));
        }

        $quarantined = Cache::get('security_monitor:dynamic_block_ips', []);
        if (is_array($quarantined) && isset($quarantined[$ip])) {
            unset($quarantined[$ip]);
            Cache::put('security_monitor:dynamic_block_ips', $quarantined, now()->addHours(24));
        }
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function hit(string $type, string $bucket, array $fields, int $threshold, string $title): void
    {
        if (! config('security_monitor.enabled', true)) {
            return;
        }

        $window = max(1, (int) config('security_monitor.window_minutes', 15));
        $key = 'security_monitor:'.$type.':'.sha1($bucket);
        $count = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $count, now()->addMinutes($window));

        if ($count < $threshold) {
            return;
        }

        $cooldownKey = 'security_monitor:alert:'.$type.':'.sha1($bucket);
        $cooldown = max(5, (int) config('security_monitor.alert_cooldown_minutes', 30));
        if (! Cache::add($cooldownKey, 1, now()->addMinutes($cooldown))) {
            return;
        }

        $fields['จำนวนใน '.$window.' นาที'] = (string) $count;
        $fields['เวลา'] = now('Asia/Bangkok')->format('d/m/Y H:i:s');

        Log::warning('SecurityMonitor: '.$title, $fields);

        if (! config('security_monitor.notify_chat', true)) {
            return;
        }

        try {
            $this->chat->notifyCard(
                $this->chat->itDepartment(),
                '⚠️ แจ้งเตือนความปลอดภัย: '.$title,
                $fields,
                '#EF4444',
                'วิกฤต',
            );
        } catch (Throwable $e) {
            Log::warning('SecurityMonitor chat notify failed: '.$e->getMessage());
        }
    }

    private function addToDynamicQuarantineFeed(string $ip): void
    {
        $minutes = max(5, (int) config('security_monitor.behavioral.quarantine_minutes', 30));
        $quarantined = Cache::get('security_monitor:dynamic_block_ips', []);
        if (! is_array($quarantined)) {
            $quarantined = [];
        }
        $nowTs = time();
        $quarantined = array_filter($quarantined, fn ($exp) => (int) $exp > $nowTs);
        $quarantined[$ip] = $nowTs + ($minutes * 60);
        Cache::put('security_monitor:dynamic_block_ips', $quarantined, now()->addHours(24));
    }

    /** @param array<string, mixed> $state */
    private function updateRadarIndex(string $ip, array $state): void
    {
        $index = Cache::get('security_monitor:risk_index', []);
        if (! is_array($index)) {
            $index = [];
        }
        $index[$ip] = $state['score'] ?? 0;
        if (count($index) > 200) {
            arsort($index);
            $index = array_slice($index, 0, 200, true);
        }
        Cache::put('security_monitor:risk_index', $index, now()->addHours(2));
    }

    private function isWhitelistedIp(string $ip): bool
    {
        $whitelist = config('security_monitor.behavioral.whitelist_ips', ['127.0.0.1', '::1']);

        return in_array($ip, is_array($whitelist) ? $whitelist : [], true);
    }

    private function redactEmail(string $email): string
    {
        $email = trim($email);
        if ($email === '' || ! str_contains($email, '@')) {
            return '(ไม่ระบุ)';
        }
        [$local, $domain] = explode('@', $email, 2);
        $keep = mb_substr($local, 0, 2);

        return $keep.str_repeat('*', max(1, mb_strlen($local) - 2)).'@'.$domain;
    }
}
