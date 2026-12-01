<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hosxp\HosxpSsoService;
use Mockery\MockInterface;
use Tests\TestCase;

class HosxpSsoTest extends TestCase
{
    private function makeUser(int $id, string $name): User
    {
        $user = new User([
            'name' => $name,
            'email' => "user{$id}@example.test",
            'username' => "user{$id}",
            'password' => '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
            'must_change_password' => false,
            'profile_completed' => true,
        ]);
        $user->id = $id;
        $user->remember_token = null;

        return $user;
    }

    public function test_hosxp_sso_logs_in_user_and_redirects_to_target_with_vn(): void
    {
        $user = $this->makeUser(99001, 'นพ.ทดสอบ ระบบ');

        $this->mock(HosxpSsoService::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('authenticateFromIp')
                ->once()
                ->with('127.0.0.1', 'doc01')
                ->andReturn([
                    'ok' => true,
                    'user' => $user,
                    'hosxp_login' => 'doc01',
                    'opd_name' => $user->name,
                    'reason' => null,
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso?hosxp_user=doc01&target=/settings/vn-script&vn=6811250001');

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertStringEndsWith('/settings/vn-script?vn=6811250001', (string) $response->headers->get('Location'));
    }

    public function test_hosxp_sso_switches_session_when_different_hosxp_user_clicks_cf(): void
    {
        $userA = $this->makeUser(99001, 'พญ.ทดสอบ หนึ่ง');
        $userB = $this->makeUser(99002, 'พว.ทดสอบ สอง');

        $this->actingAs($userA);

        $this->mock(HosxpSsoService::class, function (MockInterface $mock) use ($userB): void {
            $mock->shouldReceive('authenticateFromIp')
                ->once()
                ->with('127.0.0.1', 'nurse02')
                ->andReturn([
                    'ok' => true,
                    'user' => $userB,
                    'hosxp_login' => 'nurse02',
                    'opd_name' => $userB->name,
                    'reason' => null,
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso?hosxp_user=nurse02');

        $response->assertRedirect();
        $this->assertAuthenticatedAs($userB);
    }

    public function test_hosxp_sso_logs_out_previous_user_when_session_mismatch(): void
    {
        $userA = $this->makeUser(99001, 'พญ.ทดสอบ หนึ่ง');

        $this->actingAs($userA);

        $this->mock(HosxpSsoService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authenticateFromIp')
                ->once()
                ->with('127.0.0.1', 'fakeuser')
                ->andReturn([
                    'ok' => false,
                    'user' => null,
                    'hosxp_login' => 'doc01',
                    'opd_name' => null,
                    'reason' => 'session_mismatch',
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso?hosxp_user=fakeuser');

        $response->assertRedirect();
        $this->assertGuest();
        $this->assertStringEndsWith('/login', (string) $response->headers->get('Location'));
        $response->assertSessionHas('status');
    }

    public function test_hosxp_sso_blocks_open_redirect_and_invalid_vn(): void
    {
        $user = $this->makeUser(99001, 'นพ.ทดสอบ ระบบ');

        $this->mock(HosxpSsoService::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('authenticateFromIp')
                ->once()
                ->with('127.0.0.1', 'doc01')
                ->andReturn([
                    'ok' => true,
                    'user' => $user,
                    'hosxp_login' => 'doc01',
                    'opd_name' => $user->name,
                    'reason' => null,
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso?hosxp_user=doc01&target=//evil.com&vn=abc');

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringNotContainsString('evil.com', $location);
        $this->assertStringNotContainsString('vn=abc', $location);
    }

    public function test_hosxp_sso_setup_displays_cf_scripts_status(): void
    {
        $user = $this->makeUser(99001, 'นพ.ทดสอบ ระบบ');

        $this->actingAs($user);

        $this->mock(HosxpSsoService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getWelcomePageStatus')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'current_value' => null,
                    'matches_home' => false,
                    'matches_launcher' => false,
                    'error' => null,
                ]);

            $mock->shouldReceive('getCfFormScriptsStatus')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'scripts' => [
                        'SYS_SCREEN_FORM' => [
                            'exists' => false,
                            'app_script_id' => null,
                            'allow_user_run' => null,
                            'update_date_time' => null,
                            'has_dfm' => false,
                            'script_length' => 0,
                        ],
                        'SYS_DOCTOR_FORM' => [
                            'exists' => true,
                            'app_script_id' => 902,
                            'allow_user_run' => 'Y',
                            'update_date_time' => '2026-11-25 10:00:00',
                            'has_dfm' => false,
                            'script_length' => 240,
                        ],
                    ],
                    'error' => null,
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso/setup');

        $response->assertOk();
        $response->assertSee('SYS_SCREEN_FORM');
        $response->assertSee('SYS_DOCTOR_FORM');
        $response->assertSee('WinExec');
        $response->assertSee('TForm');
        $response->assertSee('btHub');
        $response->assertSee('btIpd');
        $response->assertSee('btClose');
        $response->assertSee('target=/ipd');
    }

    public function test_hosxp_sso_redirects_to_ipd_target(): void
    {
        $user = $this->makeUser(99001, 'นพ.ทดสอบ ระบบ');

        $this->mock(HosxpSsoService::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('authenticateFromIp')
                ->once()
                ->with('127.0.0.1', 'doc01')
                ->andReturn([
                    'ok' => true,
                    'user' => $user,
                    'hosxp_login' => 'doc01',
                    'opd_name' => $user->name,
                    'reason' => null,
                ]);
        });

        $response = $this->get('http://192.168.1.214/hosxp-sso?hosxp_user=doc01&target=/ipd');

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertStringEndsWith('/ipd', (string) $response->headers->get('Location'));
    }
}
