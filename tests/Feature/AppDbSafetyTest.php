<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppDbSafetyServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AppDbSafetyTest extends TestCase
{
    public function test_app_db_safety_guard_is_enforced(): void
    {
        $this->assertTrue(AppDbSafetyServiceProvider::isEnforced());
    }

    public function test_destructive_sql_is_blocked_before_execution_on_app_db(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BLOCKED: Destructive SQL');

        DB::connection('mysql')->statement('DROP TABLE IF EXISTS _never_drop_test');
    }

    public function test_truncate_is_blocked_before_execution_on_app_db(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('BLOCKED: Destructive SQL');

        DB::connection('mysql')->statement('TRUNCATE TABLE users');
    }

    public function test_migrate_fresh_and_db_wipe_are_prohibited(): void
    {
        $this->assertTrue(AppDbSafetyServiceProvider::isEnforced());

        $freshExit = Artisan::call('migrate:fresh');
        $this->assertNotSame(0, $freshExit);

        $wipeExit = Artisan::call('db:wipe');
        $this->assertNotSame(0, $wipeExit);
    }

    public function test_normal_read_queries_still_work_on_app_db(): void
    {
        $this->assertGreaterThan(0, User::query()->count());
    }
}
