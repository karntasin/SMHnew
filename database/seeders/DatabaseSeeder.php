<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
        ]);

        if (User::role('admin')->doesntExist()) {
            $user = User::factory()->create([
                'name' => 'Admin',
                'email' => env('ADMIN_EMAIL', 'admin@smh.local'),
                'password' => Hash::make(env('ADMIN_INITIAL_PASSWORD', '123456')),
                'must_change_password' => true,
                'profile_completed' => true,
            ]);

            $user->assignRole('admin');
        }

        $this->call([
            MenuSeeder::class,
            SyncSidebarMenusSeeder::class,
            SyncMenuPermissionsSeeder::class,
        ]);
    }
}
