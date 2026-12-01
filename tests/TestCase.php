<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $uses = array_flip(class_uses_recursive(static::class));

        if (isset($uses[RefreshDatabase::class])) {
            $defaultConn = (string) config('database.default', '');
            $dbName = strtolower((string) config("database.connections.{$defaultConn}.database", ''));

            if ($dbName === 'app_db') {
                throw new RuntimeException(
                    'BLOCKED: RefreshDatabase cannot run against protected database [app_db]. Use DatabaseTransactions or a dedicated test database.'
                );
            }
        }

        return parent::setUpTraits();
    }
}
