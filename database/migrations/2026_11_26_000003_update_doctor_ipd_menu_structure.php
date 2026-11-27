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

        $chartPermission = Permission::firstOrCreate([
            'name' => 'ipd.chart',
            'guard_name' => 'web',
        ]);

        foreach (['admin', 'superUser', 'boss', 'doctor'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($chartPermission)) {
                $role->givePermissionTo($chartPermission);
            }
        }

        // Rename root Doctor menu -> Doctor IPD
        $doctorMenu = Menu::whereNull('parent_id')
            ->where(function ($q) {
                $q->where('route', 'ipd.index')
                    ->orWhereIn('title', ['Doctor', 'Doctor IPD']);
            })
            ->first();

        if (! $doctorMenu) {
            return;
        }

        $doctorMenu->update([
            'title' => 'Doctor IPD',
        ]);

        // Keep child menus updated for MenusHub / permission mapping
        Menu::updateOrCreate(
            [
                'parent_id' => $doctorMenu->id,
                'route' => 'ipd.charts.index',
            ],
            [
                'title' => 'แฟ้มประวัติผู้ป่วยใน (IPD Chart)',
                'icon' => 'BookOpen',
                'order' => 2,
                'permission_name' => 'ipd.chart',
            ]
        );

        Menu::where('parent_id', $doctorMenu->id)
            ->where('route', 'ipd.admission-notes.create')
            ->update(['order' => 3]);

        Menu::where('parent_id', $doctorMenu->id)
            ->where('route', 'ipd.admission-notes.index')
            ->update(['order' => 4]);

        Menu::where('parent_id', $doctorMenu->id)
            ->where('route', 'ipd.discharge-summaries.create')
            ->update(['icon' => 'FileCheck', 'order' => 5]);

        Menu::where('parent_id', $doctorMenu->id)
            ->where('route', 'ipd.discharge-summaries.index')
            ->update(['order' => 6]);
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
            $doctorMenu->update(['title' => 'Doctor']);

            Menu::where('parent_id', $doctorMenu->id)
                ->where('route', 'ipd.charts.index')
                ->delete();
        }
    }
};
