<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'ipd.inpatient-summary',
            'guard_name' => 'web',
        ]);

        foreach (['admin', 'superUser', 'boss', 'doctor'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        $doctorMenu = Menu::whereNull('parent_id')
            ->where(function ($q) {
                $q->where('route', 'ipd.index')
                    ->orWhere('title', 'Doctor IPD')
                    ->orWhere('title', 'Doctor');
            })
            ->first();

        if (! $doctorMenu) {
            return;
        }

        Menu::updateOrCreate(
            [
                'parent_id' => $doctorMenu->id,
                'route' => 'ipd.inpatient-summaries.index',
            ],
            [
                'title' => 'Admit Summary',
                'icon' => 'FileSpreadsheet',
                'order' => 5,
                'permission_name' => 'ipd.inpatient-summary',
            ]
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $doctorMenu = Menu::whereNull('parent_id')
            ->where('route', 'ipd.index')
            ->first();

        if ($doctorMenu) {
            Menu::where('parent_id', $doctorMenu->id)
                ->where('route', 'ipd.inpatient-summaries.index')
                ->delete();
        }
    }
};
