<?php

namespace App\Http\Controllers\Firewall;

use App\Http\Controllers\Controller;
use App\Models\FirewallSecurityAuditFinding;
use App\Models\FirewallSecurityAuditRun;
use App\Models\ThreatIntelIndicator;
use App\Services\Firewall\SecurityAuditRuleGenerator;
use App\Services\Firewall\WebAppSecurityAuditService;
use App\Services\FortiGate\FortiGateMonitorService;
use App\Services\FortiGate\FortiGateSyslogProcessManager;
use App\Services\Security\SecurityMonitor;
use App\Services\ThaiPdfService;
use App\Services\ThreatIntel\ThreatIntelMatcher;
use App\Services\ThreatIntel\ThreatIntelSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class FirewallController extends Controller
{
    private function authorizeFirewall(): void
    {
        if (! request()->user()?->can('firewall.index')) {
            abort(403, 'ไม่มีสิทธิ์เข้าถึงโมดูลไฟร์วอลล์');
        }
    }

    public function index(): Response
    {
        $this->authorizeFirewall();
        $service = app(FortiGateMonitorService::class);

        return Inertia::render('Firewall/Dashboard', [
            'initial' => $service->dashboardData('24h'),
            'syslogStatus' => app(FortiGateSyslogProcessManager::class)->status(),
            'auditSummary' => app(WebAppSecurityAuditService::class)->latestDashboardSummary(),
            'ranges' => [
                ['value' => '1h', 'label' => '1 ชั่วโมง'],
                ['value' => '6h', 'label' => '6 ชั่วโมง'],
                ['value' => '24h', 'label' => '24 ชั่วโมง'],
                ['value' => '7d', 'label' => '7 วัน'],
            ],
        ]);
    }

    public function metrics(Request $request): JsonResponse
    {
        $this->authorizeFirewall();

        $range = $request->string('range', '24h')->toString();
        if (! in_array($range, ['1h', '6h', '24h', '7d'], true)) {
            $range = '24h';
        }

        return response()->json(
            app(FortiGateMonitorService::class)->dashboardData($range)
        );
    }

    public function pollNow(): JsonResponse
    {
        $this->authorizeFirewall();

        $service = app(FortiGateMonitorService::class);
        $result = $service->poll(false);

        return response()->json([
            'ok' => (bool) ($result['ok'] ?? false),
            'message' => $result['message'] ?? null,
            'traffic_log' => $result['traffic_log'] ?? null,
            'dhcp_hosts' => $result['dhcp_hosts'] ?? 0,
            'dashboard' => $service->dashboardData('24h'),
        ]);
    }

    public function webWatch(Request $request): Response
    {
        $this->authorizeFirewall();

        $page = max(1, (int) $request->input('page', 1));
        $logs = app(FortiGateMonitorService::class)->listLogs('web-watch', $page, 50);

        return Inertia::render('Firewall/WebWatch', [
            'logs' => $logs,
            'denyPatterns' => config('fortigate.web_deny_patterns', []),
            'watchPatterns' => config('fortigate.web_watch_patterns', []),
        ]);
    }

    public function threats(Request $request): Response
    {
        $this->authorizeFirewall();

        $page = max(1, (int) $request->input('page', 1));
        $scope = $request->string('scope', 'threats')->toString();
        if (! in_array($scope, ['threats', 'ti-hits', 'risky-ports'], true)) {
            $scope = 'threats';
        }
        $logs = app(FortiGateMonitorService::class)->listLogs($scope, $page, 50);

        return Inertia::render('Firewall/Threats', [
            'logs' => $logs,
            'scope' => $scope,
        ]);
    }

    public function logs(Request $request): Response
    {
        $this->authorizeFirewall();

        $scope = $request->string('scope', 'all')->toString();
        if (! in_array($scope, ['all', 'webfilter', 'app-ctrl', 'web-deny', 'threats', 'ti-hits', 'risky-ports', 'traffic'], true)) {
            $scope = 'all';
        }
        $page = max(1, (int) $request->input('page', 1));
        $logs = app(FortiGateMonitorService::class)->listLogs($scope, $page, 50);

        return Inertia::render('Firewall/Logs', [
            'logs' => $logs,
            'scope' => $scope,
            'trafficLogNote' => 'Traffic จาก Syslog (UDP 5514) จะโชว์ในหัวข้อ «ทราฟฟิก» — API memory/traffic ของ FortiGate เครื่องนี้ยังเป็น 404 อยู่',
        ]);
    }

    public function threatIntel(): Response
    {
        $this->authorizeFirewall();

        $page = max(1, (int) request()->input('page', 1));
        $hits = app(FortiGateMonitorService::class)->listLogs('ti-hits', $page, 30);

        return Inertia::render('Firewall/ThreatIntel', [
            'intel' => app(ThreatIntelSyncService::class)->dashboard(),
            'hits' => $hits,
        ]);
    }

    public function syncThreatIntel(Request $request): RedirectResponse
    {
        $this->authorizeFirewall();

        $feed = $request->string('feed')->toString();
        $only = $feed !== '' ? [$feed] : null;
        $results = app(ThreatIntelSyncService::class)->syncAll($only);

        $ok = collect($results)->contains(fn ($r) => ($r['status'] ?? '') === 'ok');

        return back()->with(
            $ok ? 'success' : 'warning',
            'ซิงก์ Threat Intelligence เสร็จแล้ว — '.collect($results)->map(
                fn ($r, $k) => $k.':'.($r['status'] ?? '?')
            )->implode(', ')
        );
    }

    public function storeCustomIndicator(Request $request): RedirectResponse
    {
        $this->authorizeFirewall();

        $data = $request->validate([
            'type' => 'required|in:ip,domain,url,cidr',
            'value' => 'required|string|max:512',
            'threat_type' => 'nullable|string|max:120',
        ]);

        app(ThreatIntelSyncService::class)->addCustomIndicator(
            $data['type'],
            $data['value'],
            $data['threat_type'] ?? 'custom-blacklist'
        );

        return back()->with('success', 'เพิ่มรายการ blacklist แล้ว');
    }

    public function destroyCustomIndicator(int $id): RedirectResponse
    {
        $this->authorizeFirewall();

        ThreatIntelIndicator::query()
            ->where('id', $id)
            ->whereIn('feed', ['custom', 'thai'])
            ->delete();

        app(ThreatIntelMatcher::class)->flushIndex();

        return back()->with('success', 'ลบรายการแล้ว');
    }

    public function syslogStatus(): JsonResponse
    {
        $this->authorizeFirewall();

        return response()->json(
            app(FortiGateSyslogProcessManager::class)->status()
        );
    }

    public function syslogStart(): JsonResponse
    {
        $this->authorizeFirewall();

        $result = app(FortiGateSyslogProcessManager::class)->start();

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function syslogStop(): JsonResponse
    {
        $this->authorizeFirewall();

        $result = app(FortiGateSyslogProcessManager::class)->stop();

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function securityAudit(Request $request): Response
    {
        $this->authorizeFirewall();

        $runId = $request->filled('run_id') ? max(1, (int) $request->input('run_id')) : null;

        return Inertia::render('Firewall/SecurityAudit', app(WebAppSecurityAuditService::class)->dashboardData($runId));
    }

    public function runSecurityAudit(Request $request): RedirectResponse
    {
        $this->authorizeFirewall();

        $notify = $request->boolean('notify', false);
        $run = app(WebAppSecurityAuditService::class)->runFullSelfScan(
            userId: $request->user()?->id,
            channel: 'web',
            notify: $notify,
        );

        $summary = is_array($run->summary) ? $run->summary : [];

        return redirect()
            ->route('firewall.security-audit', ['run_id' => $run->id])
            ->with('success', 'สแกนตรวจสอบความปลอดภัยเสร็จสิ้น (#'.$run->id.') — พบทั้งหมด '.($summary['total'] ?? 0).' รายการ');
    }

    public function importSecurityAudit(Request $request): RedirectResponse
    {
        $this->authorizeFirewall();

        $data = $request->validate([
            'json_text' => 'nullable|string|max:5242880',
            'json_file' => 'nullable|file|max:5120',
            'local_path' => 'nullable|string|max:260',
            'notify' => 'nullable|boolean',
        ]);

        $service = app(WebAppSecurityAuditService::class);
        $userId = $request->user()?->id;
        $notify = (bool) ($data['notify'] ?? false);

        try {
            if (! empty($data['local_path'])) {
                $run = $service->importFromLocalSkillOutput((string) $data['local_path'], $userId);
            } else {
                $raw = null;
                $sourceRef = 'findings.json';
                if ($request->hasFile('json_file')) {
                    $file = $request->file('json_file');
                    $raw = (string) file_get_contents($file->getRealPath());
                    $sourceRef = $file->getClientOriginalName() ?: 'findings.json';
                } elseif (! empty($data['json_text'])) {
                    $raw = (string) $data['json_text'];
                }

                if ($raw === null || trim($raw) === '') {
                    return back()->with('warning', 'กรุณาอัปโหลดไฟล์ findings.json วาง JSON หรือเลือกผลจาก Skill');
                }

                $run = $service->importCloudflareFindings($raw, $userId, 'web', $sourceRef, $notify);
            }
        } catch (InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()
            ->route('firewall.security-audit', ['run_id' => $run->id])
            ->with('success', 'นำเข้าผลตรวจจาก Cloudflare Security Audit (#'.$run->id.') เรียบร้อยแล้ว');
    }

    public function updateAuditFindingStatus(Request $request, int $id): RedirectResponse
    {
        $this->authorizeFirewall();

        $data = $request->validate([
            'status' => 'required|in:open,in_progress,mitigated,accepted',
            'note' => 'nullable|string|max:1000',
        ]);

        $finding = FirewallSecurityAuditFinding::query()->findOrFail($id);
        $resolved = in_array($data['status'], ['mitigated', 'accepted'], true);

        $finding->update([
            'remediation_status' => $data['status'],
            'resolution_note' => $data['note'] ?? $finding->resolution_note,
            'resolved_by' => $resolved ? $request->user()?->id : null,
            'resolved_at' => $resolved ? now() : null,
        ]);

        return back()->with('success', 'อัปเดตสถานะจุดเสี่ยงเรียบร้อยแล้ว');
    }

    public function blockIndicatorFromAudit(Request $request, int $id): RedirectResponse
    {
        $this->authorizeFirewall();

        $finding = FirewallSecurityAuditFinding::query()->findOrFail($id);
        $data = $request->validate([
            'type' => 'required|in:ip,domain,url,cidr',
            'value' => 'required|string|max:512',
            'threat_type' => 'nullable|string|max:120',
        ]);

        app(ThreatIntelSyncService::class)->addCustomIndicator(
            $data['type'],
            $data['value'],
            $data['threat_type'] ?: ('audit-'.$finding->id)
        );

        return back()->with('success', 'เพิ่ม '.$data['value'].' เข้า Threat Intel Blacklist เพื่อเฝ้าระวังแล้ว');
    }

    public function notifyAuditSummary(Request $request): RedirectResponse
    {
        $this->authorizeFirewall();

        $runId = $request->input('run_id');
        $run = $runId
            ? FirewallSecurityAuditRun::query()->findOrFail((int) $runId)
            : FirewallSecurityAuditRun::query()->orderByDesc('id')->firstOrFail();

        $sent = app(WebAppSecurityAuditService::class)->notifyRunToChat($run, true);

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent ? 'ส่งสรุปผล Security Audit #'.$run->id.' เข้าห้อง S-Chat แผนกสารสนเทศแล้ว' : 'ไม่สามารถส่งแจ้งเตือนเข้า S-Chat ได้'
        );
    }

    public function exportAuditRules(Request $request, ThaiPdfService $pdf): HttpResponse
    {
        $this->authorizeFirewall();

        $format = $request->string('format', 'cli')->toString();
        $runId = $request->input('run_id');
        $run = $runId
            ? FirewallSecurityAuditRun::query()->findOrFail((int) $runId)
            : FirewallSecurityAuditRun::query()->orderByDesc('id')->firstOrFail();

        $findings = $run->findings()->orderBy('id')->get();
        $generator = app(SecurityAuditRuleGenerator::class);

        if ($format === 'pdf') {
            $impact = $request->string('impact', 'all')->toString();
            if (! in_array($impact, ['all', 'safe'], true)) {
                $impact = 'all';
            }

            $reportData = $generator->preparePdfReportData($run, $impact);
            [$fontRegularUri, $fontBoldUri] = $pdf->fontUris('sarabun');

            $html = view('firewall.security-audit-pdf', array_merge($reportData, [
                'reportTitle' => $impact === 'safe'
                    ? 'รายงานสรุปความปลอดภัย & แนวทางแก้ไขที่ไม่กระทบ Web App'
                    : 'รายงานสรุปความปลอดภัย & วิเคราะห์ผลกระทบ Web App',
                'fontRegularUri' => $fontRegularUri,
                'fontBoldUri' => $fontBoldUri,
                'generatedAt' => now('Asia/Bangkok')->format('d/m/Y H:i:s'),
                'runFinishedAt' => $run->finished_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i:s') ?? '-',
            ]))->render();

            $binary = $pdf->render($html, 'portrait', true, 'sarabun');
            $suffix = $impact === 'safe' ? '-safe' : '';

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="security-audit-report-run-'.$run->id.$suffix.'.pdf"',
            ]);
        }

        if ($format === 'csv') {
            $content = $generator->buildCsvReport($run, $findings);

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="security-audit-run-'.$run->id.'.csv"',
            ]);
        }

        if ($format === 'md') {
            $content = $generator->buildMarkdownReport($run, $findings);

            return response($content, 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="security-audit-run-'.$run->id.'.md"',
            ]);
        }

        $content = $generator->buildCliBundle($findings);

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="fortigate-audit-rules-run-'.$run->id.'.txt"',
        ]);
    }

    public function ingestAuditWebhook(Request $request): JsonResponse
    {
        $expected = (string) config('fortigate.audit.ingest_token', '');
        $provided = (string) ($request->bearerToken() ?: $request->header('X-Audit-Token', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $raw = $request->getContent();
        if ($raw === '' && $request->has('findings')) {
            $raw = (string) json_encode($request->input('findings'), JSON_UNESCAPED_UNICODE);
        }

        try {
            $run = app(WebAppSecurityAuditService::class)->importCloudflareFindings(
                rawJson: $raw,
                userId: null,
                channel: 'webhook',
                sourceRef: (string) $request->header('X-Audit-Source', 'webhook-ingest'),
                notify: $request->boolean('notify', true),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $run->id,
            'summary' => $run->summary,
        ]);
    }

    public function externalThreatFeed(Request $request, SecurityMonitor $monitor): HttpResponse
    {
        $expected = (string) config('security_monitor.external_feed_token', '');
        $provided = (string) ($request->bearerToken() ?: $request->header('X-Feed-Token', '') ?: $request->query('token', ''));

        $clientIp = (string) $request->ip();
        $isInternal = $clientIp !== '' && ! filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

        $authorized = ($expected !== '' && $provided !== '' && hash_equals($expected, $provided))
            || ($expected === '' && $isInternal);

        if (! $authorized) {
            return response("Unauthorized\n", 401, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $ips = $monitor->dynamicBlocklistIps();
        $body = $ips === [] ? "# Empty dynamic blocklist\n" : implode("\n", $ips)."\n";

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }

    public function clearBehavioralIp(Request $request, SecurityMonitor $monitor): RedirectResponse
    {
        $this->authorizeFirewall();

        $data = $request->validate([
            'ip' => 'required|ip',
        ]);

        $monitor->clearIpRisk($data['ip']);

        return back()->with('success', 'ล้างสถานะความเสี่ยงและปลดการกักกัน IP '.$data['ip'].' แล้ว');
    }

    public function blockBehavioralIp(Request $request, SecurityMonitor $monitor, ThreatIntelSyncService $ti): RedirectResponse
    {
        $this->authorizeFirewall();

        $data = $request->validate([
            'ip' => 'required|ip',
        ]);

        $ti->addCustomIndicator('ip', $data['ip'], 'ai-behavioral-block');

        return back()->with('success', 'เพิ่ม '.$data['ip'].' เข้า Threat Intel Blacklist และ External Threat Feed แล้ว');
    }
}
