<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Hosxp\HosxpSsoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class HosxpSsoTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(string $name): User
    {
        $suffix = str_replace('.', '', uniqid('', true));

        return User::create([
            'name' => $name,
            'username' => 'u_'.$suffix,
            'email' => 'u_'.$suffix.'@example.com',
            'password' => Hash::make('password'),
            'must_change_password' => false,
        ]);
    }

    private function appUrl(string $path): string
    {
        return 'http://192.168.1.214/'.ltrim($path, '/');
    }

    public function test_normalize_full_name_strips_thai_prefixes_and_military_ranks(): void
    {
        $service = new HosxpSsoService();

        $this->assertSame('สมชาย ใจดี', $service->normalizeFullName('นพ.สมชาย   ใจดี'));
        $this->assertSame('สมหญิง รักชาติ', $service->normalizeFullName('ร.อ.หญิง สมหญิง รักชาติ'));
        $this->assertSame('เกรียงไกร มั่นคง', $service->normalizeFullName('พ.อ.(พิเศษ) เกรียงไกร มั่นคง'));
        $this->assertSame('วิภา สุขใจ', $service->normalizeFullName('นางสาว วิภา สุขใจ'));
    }

    public function test_find_unique_user_by_full_name_matches_single_user_and_rejects_ambiguous(): void
    {
        $service = new HosxpSsoService();

        $unique = $this->createTestUser('ทดสอบเอสเอสโอ หนึ่งเดียว');
        $found = $service->findUniqueUserByFullName('นพ.ทดสอบเอสเอสโอ หนึ่งเดียว');
        $this->assertNotNull($found);
        $this->assertSame($unique->id, $found->id);

        // สร้างชื่อซ้ำอีก 1 คน → ต้องปฏิเสธ (คืน null)
        $this->createTestUser('ทดสอบเอสเอสโอ หนึ่งเดียว');
        $this->assertNull($service->findUniqueUserByFullName('นายทดสอบเอสเอสโอ หนึ่งเดียว'));
    }

    public function test_plan1_hosxp_home_authenticates_matching_user(): void
    {
        $user = $this->createTestUser('สมชาย ใจดี');

        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('authenticateFromIp')
            ->once()
            ->andReturn([
                'ok' => true,
                'user' => $user,
                'hosxp_login' => 'somchai',
                'opd_name' => 'นพ.สมชาย ใจดี',
                'reason' => null,
            ]);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->get($this->appUrl('/hosxp-home'));

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect();
        $this->assertStringContainsString('menus-hub', (string) $response->headers->get('Location'));
    }

    public function test_plan1_launcher_mode_renders_lightweight_blade_view(): void
    {
        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('resolveOnlineSessionByIp')
            ->once()
            ->andReturn(['loginname' => 'PC', 'kskloginname' => 'สมชาย', 'computername' => '127.0.0.1']);
        $mock->shouldReceive('resolveOpdUserFromOnlineSession')
            ->once()
            ->andReturn(['loginname' => 'สมชาย', 'name' => 'นพ.สมชาย ใจดี']);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->get($this->appUrl('/hosxp-home?mode=launcher'));

        $response->assertStatus(200);
        $response->assertSee('นพ.สมชาย ใจดี');
        $response->assertSee('smh-chrome:');
        $response->assertSee('smh-chrome.reg');
        $response->assertDontSee('microsoft-edge:');
        $response->assertDontSee('เปิดในหน้าต่างนี้');

        $regResponse = $this->get($this->appUrl('/hosxp-home/smh-chrome.reg'));
        $regResponse->assertStatus(200);
        $regResponse->assertSee('HKEY_CURRENT_USER\\Software\\Classes\\smh-chrome', false);
    }

    public function test_plan1_falls_back_to_login_when_no_online_session(): void
    {
        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('authenticateFromIp')
            ->once()
            ->andReturn([
                'ok' => false,
                'user' => null,
                'hosxp_login' => null,
                'opd_name' => null,
                'reason' => 'no_online_session',
            ]);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->get($this->appUrl('/hosxp-home'));

        $this->assertGuest();
        $response->assertRedirect();
        $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
    }

    public function test_plan2_hosxp_sso_redirects_to_safe_target_and_blocks_open_redirect(): void
    {
        $user = $this->createTestUser('สมหญิง รักชาติ');

        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('authenticateFromIp')
            ->once()
            ->with('127.0.0.1', 'somying')
            ->andReturn([
                'ok' => true,
                'user' => $user,
                'hosxp_login' => 'somying',
                'opd_name' => 'ร.อ.หญิง สมหญิง รักชาติ',
                'reason' => null,
            ]);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->get($this->appUrl('/hosxp-sso?hosxp_user=somying&target=/pharmacy'));

        $this->assertAuthenticatedAs($user);
        $this->assertStringEndsWith('/pharmacy', (string) $response->headers->get('Location'));

        // ทดสอบป้องกัน Open Redirect เมื่อมี session แล้ว
        $evil = $this->get($this->appUrl('/hosxp-sso?target=//evil.example.com'));
        $this->assertStringContainsString('menus-hub', (string) $evil->headers->get('Location'));
        $this->assertStringNotContainsString('evil.example.com', (string) $evil->headers->get('Location'));
    }

    public function test_plan2_rejects_session_mismatch(): void
    {
        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('authenticateFromIp')
            ->once()
            ->with('127.0.0.1', 'admin')
            ->andReturn([
                'ok' => false,
                'user' => null,
                'hosxp_login' => 'somchai',
                'opd_name' => null,
                'reason' => 'session_mismatch',
            ]);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->get($this->appUrl('/hosxp-sso?hosxp_user=admin'));

        $this->assertGuest();
        $this->assertStringContainsString('/login', (string) $response->headers->get('Location'));
    }

    public function test_setup_page_requires_auth_and_renders_welcome_page_status(): void
    {
        $guestResponse = $this->get($this->appUrl('/hosxp-sso/setup'));
        $guestResponse->assertRedirect();
        $this->assertStringContainsString('/login', (string) $guestResponse->headers->get('Location'));

        $user = $this->createTestUser('ผู้ดูแล ทดสอบ');

        $mock = Mockery::mock(HosxpSsoService::class);
        $mock->shouldReceive('getWelcomePageStatus')
            ->once()
            ->andReturn([
                'ok' => true,
                'current_value' => 'http://192.168.1.214/sss/my-app/public/hosxp-home',
                'matches_home' => true,
                'matches_launcher' => false,
                'error' => null,
            ]);
        $emptyScript = [
            'exists' => false,
            'app_script_id' => null,
            'allow_user_run' => null,
            'update_date_time' => null,
            'has_dfm' => false,
            'script_length' => 0,
        ];
        $mock->shouldReceive('getCfFormScriptsStatus')
            ->once()
            ->andReturn([
                'ok' => true,
                'scripts' => [
                    'SYS_SCREEN_FORM' => $emptyScript,
                    'SYS_DOCTOR_FORM' => $emptyScript,
                ],
                'error' => null,
            ]);
        $this->app->instance(HosxpSsoService::class, $mock);

        $response = $this->actingAs($user)->get($this->appUrl('/hosxp-sso/setup'));

        $response->assertStatus(200);
        $response->assertSee('ตั้งค่าตรงกับระบบแล้ว');
        $response->assertSee('WinExec');
    }
}
