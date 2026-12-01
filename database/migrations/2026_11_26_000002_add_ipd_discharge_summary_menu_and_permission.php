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
            'name' => 'ipd.discharge-summary',
            'guard_name' => 'web',
        ]);

        foreach (['admin', 'superUser', 'boss', 'doctor'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        // Locate parent Doctor menu (route = ipd.index, parent_id = null)
        $doctorMenu = Menu::whereNull('parent_id')
            ->where(function ($q) {
                $q->where('route', 'ipd.index')
                    ->orWhere('title', 'Doctor');
            })
            ->first();

        if (! $doctorMenu) {
            return;
        }

        // Clarify existing Admission Note history menu title so it is distinct from Discharge Summary
        Menu::where('parent_id', $doctorMenu->id)
            ->where('route', 'ipd.admission-notes.index')
            ->where('title', 'ประวัติแบบบันทึก')
            ->update(['title' => 'ประวัติ Admission Note']);

        Menu::updateOrCreate(
            [
                'parent_id' => $doctorMenu->id,
                'route' => 'ipd.discharge-summaries.create',
            ],
            [
                'title' => 'แบบบันทึกจำหน่าย (Discharge Summary)',
                'icon' => 'FileCheck2',
                'order' => 4,
                'permission_name' => 'ipd.discharge-summary',
            ]
        );

        Menu::updateOrCreate(
            [
                'parent_id' => $doctorMenu->id,
                'route' => 'ipd.discharge-summaries.index',
            ],
            [
                'title' => 'ประวัติ Discharge Summary',
                'icon' => 'ClipboardList',
                'order' => 5,
                'permission_name' => 'ipd.discharge-summary',
            ]
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $doctorMenu = Menu::whereNull('parent_id')
            ->where(function ($q) {
                $q->where('route', 'ipd.index')
                    ->orWhere('title', 'Doctor');
            })
            ->first();

        if ($doctorMenu) {
            Menu::where('parent_id', $doctorMenu->id)
                ->whereIn('route', ['ipd.discharge-summaries.create', 'ipd.discharge-summaries.index'])
                ->delete();

            Menu::where('parent_id', $doctorMenu->id)
                ->where('route', 'ipd.admission-notes.index')
                ->where('title', 'ประวัติ Admission Note')
                ->update(['title' => 'ประวัติแบบบันทึก']);
        }
    }
};
