<?php

namespace App\Providers;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppDbSafetyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        self::enforce();
    }

    /**
     * เรียกได้ทั้งจาก Provider เองและจาก AppServiceProvider::boot()
     * โดยผูกสถานะไว้กับ container ปัจจุบัน (app()) เพื่อให้ทำงานซ้ำได้ทุกครั้งที่สร้าง app ใหม่ใน Test
     */
    public static function enforce(): void
    {
        $app = app();
        if ($app->bound('app_db.safety_enforced') || ! self::isProtectedAppDb()) {
            return;
        }

        $app->instance('app_db.safety_enforced', true);

        // บล็อกคำสั่ง Artisan ที่ล้างฐานข้อมูล: migrate:fresh, migrate:refresh, migrate:reset, db:wipe
        DB::prohibitDestructiveCommands(true);

        $guard = function (string $query): void {
            $sql = strtolower(trim($query));
            $sql = preg_replace('/^(?:\/\*.*?\*\/\s*)+/s', '', $sql) ?? $sql;
            $sql = preg_replace('/\s+/', ' ', ltrim($sql)) ?? $sql;

            foreach (['drop table', 'drop database', 'truncate '] as $blockedPrefix) {
                if (str_starts_with($sql, $blockedPrefix)) {
                    throw new RuntimeException(
                        "BLOCKED: Destructive SQL [{$blockedPrefix}] attempted on protected app_db."
                    );
                }
            }
        };

        DB::connection('mysql')->beforeExecuting(function (string $query, array $bindings, Connection $connection) use ($guard): void {
            $guard($query);
        });

        DB::listen(function ($query) use ($guard): void {
            if ($query->connectionName !== 'mysql') {
                return;
            }

            $guard((string) $query->sql);
        });
    }

    public static function isEnforced(): bool
    {
        return app()->bound('app_db.safety_enforced');
    }

    private static function isProtectedAppDb(): bool
    {
        $mysqlDb = strtolower((string) config('database.connections.mysql.database', ''));

        return $mysqlDb === 'app_db';
    }
}
