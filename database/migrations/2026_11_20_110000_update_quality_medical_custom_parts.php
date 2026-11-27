<?php

use App\Models\QualityMedicalEquipmentProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. เพิ่มฟิลด์ maintenance_parts ในตาราง quality_medical_equipment_profiles
        Schema::table('quality_medical_equipment_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('quality_medical_equipment_profiles', 'maintenance_parts')) {
                $table->json('maintenance_parts')->nullable()->after('pm_cycle_months');
            }
        });

        // 2. เพิ่มฟิลด์ replaced_parts ในตาราง quality_medical_inspections
        Schema::table('quality_medical_inspections', function (Blueprint $table) {
            if (!Schema::hasColumn('quality_medical_inspections', 'replaced_parts')) {
                $table->json('replaced_parts')->nullable()->after('action_calibrated');
            }
        });

        // 3. Migrate ข้อมูลเดิมจาก battery และ gasket เข้าสู่ maintenance_parts
        $profiles = QualityMedicalEquipmentProfile::all();
        foreach ($profiles as $profile) {
            if (!empty($profile->maintenance_parts)) {
                continue;
            }

            $parts = [];
            // ถ้ามีข้อมูลถ่านเดิม
            if ($profile->battery_replace_cycle_months || $profile->next_battery_replace_date) {
                $parts[] = [
                    'id' => 'part_battery',
                    'name' => 'แบตเตอรี่ / ถ่านสำรอง',
                    'cycle_months' => (int) ($profile->battery_replace_cycle_months ?: 12),
                    'last_replaced_date' => $profile->last_battery_replace_date ? (is_string($profile->last_battery_replace_date) ? substr($profile->last_battery_replace_date, 0, 10) : $profile->last_battery_replace_date->format('Y-m-d')) : null,
                    'next_due_date' => $profile->next_battery_replace_date ? (is_string($profile->next_battery_replace_date) ? substr($profile->next_battery_replace_date, 0, 10) : $profile->next_battery_replace_date->format('Y-m-d')) : null,
                ];
            }

            // ถ้ามีข้อมูลยางรองเดิม
            if ($profile->gasket_replace_cycle_months || $profile->next_gasket_replace_date) {
                $parts[] = [
                    'id' => 'part_gasket',
                    'name' => 'ยางรอง / ปะเก็น / ซีลกันรั่ว',
                    'cycle_months' => (int) ($profile->gasket_replace_cycle_months ?: 6),
                    'last_replaced_date' => $profile->last_gasket_replace_date ? (is_string($profile->last_gasket_replace_date) ? substr($profile->last_gasket_replace_date, 0, 10) : $profile->last_gasket_replace_date->format('Y-m-d')) : null,
                    'next_due_date' => $profile->next_gasket_replace_date ? (is_string($profile->next_gasket_replace_date) ? substr($profile->next_gasket_replace_date, 0, 10) : $profile->next_gasket_replace_date->format('Y-m-d')) : null,
                ];
            }

            if (!empty($parts)) {
                $profile->maintenance_parts = $parts;
                $profile->saveQuietly();
            }
        }
    }

    public function down(): void
    {
        Schema::table('quality_medical_equipment_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('quality_medical_equipment_profiles', 'maintenance_parts')) {
                $table->dropColumn('maintenance_parts');
            }
        });

        Schema::table('quality_medical_inspections', function (Blueprint $table) {
            if (Schema::hasColumn('quality_medical_inspections', 'replaced_parts')) {
                $table->dropColumn('replaced_parts');
            }
        });
    }
};
