<?php

namespace Tests\Feature;

use App\Models\FirewallSecurityAuditFinding;
use App\Models\FirewallSecurityAuditRun;
use App\Models\User;
use App\Services\Firewall\WebAppSecurityAuditService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FirewallSecurityAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'http://localhost');
        URL::forceRootUrl('http://localhost');
    }

    private function makeUser(bool $withPermission = true): User
    {
        $suffix = bin2hex(random_bytes(4));
        $user = User::forceCreate([
            'name' => 'Audit Tester '.$suffix,
            'email' => 'audit_'.$suffix.'@smh.local',
            'username' => 'audit_'.$suffix,
            'password' => Hash::make('StrongPass#2026'),
            'must_change_password' => false,
            'profile_completed' => true,
        ]);

        if ($withPermission) {
            Permission::firstOrCreate(['name' => 'firewall.index', 'guard_name' => 'web']);
            $user->givePermissionTo('firewall.index');
        }

        return $user;
    }

    public function test_guests_cannot_access_security_audit(): void
    {
        $this->get('/firewall/security-audit')->assertRedirect('http://localhost/login');
    }

    public function test_users_without_firewall_permission_receive_403(): void
    {
        $user = $this->makeUser(false);

        $this->actingAs($user)
            ->get('/firewall/security-audit')
            ->assertForbidden();
    }

    public function test_authorized_user_can_view_and_run_security_audit(): void
    {
        $user = $this->makeUser(true);

        $this->actingAs($user)
            ->get('/firewall/security-audit')
            ->assertOk();

        $response = $this->actingAs($user)
            ->withSession(['_token' => 'test-csrf'])
            ->withHeaders(['X-CSRF-TOKEN' => 'test-csrf'])
            ->post('/firewall/security-audit/run');

        $response->assertRedirect();

        $run = FirewallSecurityAuditRun::query()->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame('hybrid', $run->mode);
        $this->assertGreaterThan(0, $run->findings()->count());
    }

    public function test_can_import_cloudflare_findings_json_and_generate_rules(): void
    {
        $user = $this->makeUser(true);

        $payload = json_encode([
            [
                'verdict' => 'confirmed',
                'fingerprint' => 'test:auth:bypass_sample',
                'title' => 'Sample Auth Bypass',
                'description' => 'Unauthenticated request reaches admin export handler.',
                'root_cause' => 'Missing auth middleware on export route.',
                'intended_behavior' => 'Require authenticated admin role.',
                'severity' => ['overall' => 'high', 'likelihood' => 'medium', 'impact' => 'high'],
                'trace' => [
                    ['kind' => 'entrypoint', 'file' => 'routes/web.php', 'line' => 10, 'scope' => 'web', 'description' => 'Route::get'],
                    ['kind' => 'sink', 'file' => 'app/Http/Controllers/TestController.php', 'line' => 25, 'scope' => 'export', 'description' => 'Exports data'],
                ],
                'evidence' => [
                    ['file' => 'routes/web.php', 'line' => 10, 'description' => 'No auth middleware'],
                ],
                'remediation' => [
                    'strategy' => 'Wrap route inside auth and permission middleware.',
                    'steps' => ['Add auth middleware', 'Check permission'],
                ],
            ],
            [
                'verdict' => 'needs_validation',
                'fingerprint' => 'test:proxy:forwarded_host',
                'title' => 'Proxy Header Trust Needs Validation',
                'description' => 'X-Forwarded-Host trust depends on edge proxy config.',
                'claimed_root_cause' => 'Proxy strips/preserves header outside repo.',
                'blockers' => [['description' => 'Edge proxy rules not in repo']],
                'validation_plan' => ['deployment' => 'Inspect Apache VirtualHost ProxyPass'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $this->actingAs($user)
            ->withSession(['_token' => 'test-csrf'])
            ->withHeaders(['X-CSRF-TOKEN' => 'test-csrf'])
            ->post('/firewall/security-audit/import', ['json_text' => $payload])
            ->assertRedirect();

        $run = FirewallSecurityAuditRun::query()->where('mode', 'imported')->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame(2, $run->findings()->count());

        /** @var FirewallSecurityAuditFinding $finding */
        $finding = $run->findings()->where('fingerprint', 'test:auth:bypass_sample')->firstOrFail();
        $this->assertSame('high', $finding->severity);
        $this->assertNotEmpty($finding->fortigate_rules);
        $this->assertNotEmpty($finding->webapp_remediation);

        $this->actingAs($user)
            ->withSession(['_token' => 'test-csrf'])
            ->withHeaders(['X-CSRF-TOKEN' => 'test-csrf'])
            ->patch("/firewall/security-audit/findings/{$finding->id}/status", ['status' => 'mitigated'])
            ->assertRedirect();

        $this->assertSame('mitigated', $finding->fresh()->remediation_status);
    }

    public function test_webhook_ingest_requires_valid_token(): void
    {
        config()->set('fortigate.audit.ingest_token', 'secret-audit-token-123');

        $payload = [
            [
                'verdict' => 'confirmed',
                'fingerprint' => 'webhook:sample:1',
                'title' => 'Webhook Sample Finding',
                'description' => 'Detected via CI pipeline.',
                'severity' => 'medium',
            ],
        ];

        $this->postJson('/api/firewall/security-audit/ingest', $payload)
            ->assertUnauthorized();

        $this->withHeaders(['Authorization' => 'Bearer secret-audit-token-123'])
            ->postJson('/api/firewall/security-audit/ingest', $payload)
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_service_exports_cli_and_markdown(): void
    {
        $service = app(WebAppSecurityAuditService::class);
        $run = $service->runFullSelfScan(null, 'cli', false);

        $firstFinding = $run->findings()->firstOrFail();
        $this->assertArrayHasKey('impact_level', $firstFinding->webapp_remediation);
        $this->assertArrayHasKey('impact_summary_th', $firstFinding->webapp_remediation);
        $this->assertArrayHasKey('safe_alternative_th', $firstFinding->webapp_remediation);

        $user = $this->makeUser(true);

        $this->actingAs($user)
            ->get("/firewall/security-audit/export?run_id={$run->id}&format=cli")
            ->assertOk()
            ->assertSee('FortiGate CLI Security Rules');

        $this->actingAs($user)
            ->get("/firewall/security-audit/export?run_id={$run->id}&format=md")
            ->assertOk()
            ->assertSee('รายงานตรวจสอบความปลอดภัย');

        $pdfFull = $this->actingAs($user)
            ->get("/firewall/security-audit/export?run_id={$run->id}&format=pdf&impact=all");
        $pdfFull->assertOk();
        $this->assertSame('application/pdf', $pdfFull->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfFull->getContent());

        $pdfSafe = $this->actingAs($user)
            ->get("/firewall/security-audit/export?run_id={$run->id}&format=pdf&impact=safe");
        $pdfSafe->assertOk();
        $this->assertSame('application/pdf', $pdfSafe->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfSafe->getContent());
    }

    public function test_dev_routes_require_localhost_or_super_admin_and_scanner_reflects_fix(): void
    {
        // Non-localhost guest is redirected to login
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/dev/config-cache')
            ->assertRedirect('http://localhost/login');

        // Normal user without Super Admin role gets 403
        $regularUser = $this->makeUser(false);
        $this->actingAs($regularUser)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/dev/config-cache')
            ->assertForbidden();

        // Localhost server call passes RestrictDevRouteAccess middleware cleanly
        $middleware = new \App\Http\Middleware\RestrictDevRouteAccess();
        $localReq = \Illuminate\Http\Request::create('/dev/config-cache', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $res = $middleware->handle($localReq, fn () => response('OK', 200));
        $this->assertSame(200, $res->getStatusCode());

        // Self-scan no longer reports unauthenticated /dev/* or trustProxies('*')
        $run = app(WebAppSecurityAuditService::class)->runFullSelfScan(null, 'cli', false);
        $fingerprints = $run->findings()->pluck('fingerprint')->all();
        $this->assertNotContains('webapp:routes/web.php:unauthenticated_dev_routes', $fingerprints);
        $this->assertNotContains('webapp:bootstrap/app.php:trust_all_proxies', $fingerprints);
    }

    public function test_tunnel_api_dual_mode_token_and_input_validation(): void
    {
        config()->set('services.im_agent.report_token', 'agent-secret-xyz');
        config()->set('services.im_agent.require_token', false);

        // Soft-rollout allows legacy agent without token (422 only because payload lacks identity, not 401)
        $this->postJson('/api/im/agent/report', [])
            ->assertStatus(422);

        // Invalid token is always rejected even in soft-rollout mode
        $this->withHeaders(['X-Agent-Token' => 'wrong-token'])
            ->postJson('/api/im/agent/report', ['hostname' => 'PC-TEST'])
            ->assertUnauthorized();

        // Hard-enforce blocks missing token
        config()->set('services.im_agent.require_token', true);
        $this->postJson('/api/im/agent/report', ['hostname' => 'PC-TEST'])
            ->assertUnauthorized();

        // HOSxP VN endpoint rejects invalid VN format and enforces token when enabled
        config()->set('services.hosxp_vn.api_token', 'vn-secret-xyz');
        config()->set('services.hosxp_vn.require_token', true);

        $this->postJson('/api/hosxp/vn-check', ['vn' => '6901010001'])
            ->assertUnauthorized();

        $this->withHeaders(['X-Vn-Token' => 'vn-secret-xyz'])
            ->postJson('/api/hosxp/vn-check', ['vn' => 'bad;sql'])
            ->assertStatus(422);
    }

    public function test_behavioral_ai_defense_canary_and_external_feed_and_csv_export(): void
    {
        // Calling a canary trap increases behavioral risk score and exposes public IP in external feed
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->get('/backup.sql')
            ->assertNotFound();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->get('/swagger.json')
            ->assertNotFound();

        $monitor = app(\App\Services\Security\SecurityMonitor::class);
        $radar = $monitor->behavioralRadarSummary();
        $entry = collect($radar)->firstWhere('ip', '198.51.100.42');
        $this->assertNotNull($entry);
        $this->assertGreaterThanOrEqual(80, $entry['score']);
        $this->assertTrue((bool) ($entry['quarantined'] ?? false));

        // External Threat Feed requires token when configured and lists the quarantined IP
        config()->set('security_monitor.external_feed_token', 'feed-secret-999');
        $this->get('/api/firewall/threat-intel/external-feed.txt')->assertUnauthorized();

        $feedRes = $this->get('/api/firewall/threat-intel/external-feed.txt?token=feed-secret-999');
        $feedRes->assertOk();
        $this->assertStringContainsString('198.51.100.42', $feedRes->getContent());

        // Clear IP removes it from radar & feed
        $monitor->clearIpRisk('198.51.100.42');

        // CSV Export & CVSS/NCSA metadata work cleanly
        $run = app(WebAppSecurityAuditService::class)->runFullSelfScan(null, 'cli', false);
        $first = $run->findings()->firstOrFail();
        $this->assertArrayHasKey('cvss_score', $first->webapp_remediation);
        $this->assertArrayHasKey('ncsa_category', $first->webapp_remediation);

        $user = $this->makeUser(true);
        $csvRes = $this->actingAs($user)
            ->get("/firewall/security-audit/export?run_id={$run->id}&format=csv");
        $csvRes->assertOk();
        $this->assertStringContainsString('ThaiCERT / NCSA Category', $csvRes->getContent());
    }

    public function test_ai_endpoints_mask_gemini_raw_errors_and_enforce_throttle(): void
    {
        config()->set('services.gemini.api_key', 'dummy-gemini-key');
        config()->set('services.openthai_ocr.enabled', false);

        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(
                '{"error":{"message":"SECRET_UPSTREAM_INTERNAL_DETAIL"}}',
                500
            ),
        ]);

        $user = $this->makeUser(true);
        $pdfUpload = \Illuminate\Http\UploadedFile::fake()->create('memo.pdf', 10, 'application/pdf');

        // 1. Active endpoint DocumentController::summarizeAi never leaks raw upstream body
        $res = $this->actingAs($user)
            ->withSession(['_token' => 'test-csrf'])
            ->withHeaders(['X-CSRF-TOKEN' => 'test-csrf'])
            ->postJson(route('documents.summarizeAi'), ['file' => $pdfUpload]);

        $res->assertStatus(503);
        $this->assertStringNotContainsString('SECRET_UPSTREAM_INTERNAL_DETAIL', $res->getContent());

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            return $request->hasHeader('x-goog-api-key', 'dummy-gemini-key')
                && ! str_contains($request->url(), 'key=dummy-gemini-key');
        });

        // 2. Legacy AdminDocumentController::summarizeAi also masks error & uses header key
        $legacyCtrl = new \App\Http\Controllers\AdminDocumentController();
        $legacyReq = \Illuminate\Http\Request::create('/legacy-ai', 'POST', [], [], ['file' => $pdfUpload]);
        $legacyReq->setUserResolver(fn () => $user);
        $legacyRes = $legacyCtrl->summarizeAi($legacyReq);

        $this->assertSame(502, $legacyRes->getStatusCode());
        $this->assertStringNotContainsString('SECRET_UPSTREAM_INTERNAL_DETAIL', $legacyRes->getContent());

        // 3. Route documents.summarizeAi has throttle:15,1 middleware
        $route = app('router')->getRoutes()->getByName('documents.summarizeAi');
        $this->assertNotNull($route);
        $this->assertTrue(
            collect($route->gatherMiddleware())->contains(fn ($m) => str_starts_with((string) $m, 'throttle:15,1'))
        );

        // 4. Security Audit scanner no longer flags webapp:ai:raw_error_and_quota_exposure
        $run = app(WebAppSecurityAuditService::class)->runFullSelfScan(null, 'cli', false);
        $this->assertNotContains('webapp:ai:raw_error_and_quota_exposure', $run->findings()->pluck('fingerprint')->all());
    }
}
