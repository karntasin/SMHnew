<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. ตารางเทมเพลตเช็คลิสต์ตรวจสอบ
        Schema::create('quality_medical_checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 100)->nullable();
            $table->string('risk_level', 10)->nullable();
            $table->json('items'); // array of checklist items
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 2. ตารางโปรไฟล์และการตั้งค่าวงรอบบำรุงรักษา/แจ้งเตือนของเครื่องมือแพทย์ (เชื่อมกับ env_assets)
        Schema::create('quality_medical_equipment_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('env_asset_id')->constrained('env_assets')->cascadeOnDelete()->unique();
            $table->string('device_category', 100)->nullable();
            $table->enum('risk_level', ['A', 'B', 'C', 'N'])->default('B')->index('qme_risk_idx');
            
            // วงรอบการบำรุงรักษาเชิงป้องกัน (PM)
            $table->unsignedSmallInteger('pm_cycle_months')->default(6);
            $table->date('last_pm_date')->nullable();
            $table->date('next_pm_date')->nullable();
            $table->index('next_pm_date', 'qme_next_pm_idx');

            // วงรอบการเปลี่ยนถ่าน/แบตเตอรี่
            $table->unsignedSmallInteger('battery_replace_cycle_months')->nullable()->default(12);
            $table->date('last_battery_replace_date')->nullable();
            $table->date('next_battery_replace_date')->nullable();
            $table->index('next_battery_replace_date', 'qme_next_battery_idx');

            // วงรอบการเปลี่ยนยางรอง/ปะเก็น/ท่อยาง/ซีล
            $table->unsignedSmallInteger('gasket_replace_cycle_months')->nullable()->default(6);
            $table->date('last_gasket_replace_date')->nullable();
            $table->date('next_gasket_replace_date')->nullable();
            $table->index('next_gasket_replace_date', 'qme_next_gasket_idx');

            // วงรอบการสอบเทียบ (Calibration)
            $table->unsignedSmallInteger('calibration_cycle_months')->nullable()->default(12);
            $table->date('last_calibration_date')->nullable();
            $table->date('next_calibration_date')->nullable();
            $table->index('next_calibration_date', 'qme_next_cal_idx');

            // เทมเพลตเช็คลิสต์เริ่มต้น
            $table->foreignId('default_template_id')->nullable()->constrained('quality_medical_checklist_templates')->nullOnDelete();

            // QR Token สำหรับสแกนเข้าตรวจ
            $table->string('qr_token', 64)->unique();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 3. ตารางบันทึกการบำรุงรักษา/การตรวจเช็คลิสต์ พร้อมรูปถ่าย
        Schema::create('quality_medical_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('quality_medical_equipment_profiles')->cascadeOnDelete();
            $table->foreignId('env_asset_id')->constrained('env_assets')->cascadeOnDelete();
            $table->enum('inspection_type', ['pm', 'routine', 'calibration', 'battery_gasket', 'emergency'])->default('pm');
            $table->date('inspection_date')->index('qmi_date_idx');
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('inspector_name');
            $table->foreignId('template_id')->nullable()->constrained('quality_medical_checklist_templates')->nullOnDelete();
            
            // ผลการตรวจ
            $table->enum('overall_result', ['pass', 'fail', 'conditional_pass', 'needs_repair'])->default('pass');
            $table->json('checklist_results')->nullable(); // คำตอบแต่ละข้อ
            
            // การปฏิบัติการเฉพาะจุด
            $table->boolean('action_battery_replaced')->default(false);
            $table->boolean('action_gasket_replaced')->default(false);
            $table->boolean('action_calibrated')->default(false);

            // บันทึกและข้อเสนอแนะ
            $table->text('findings')->nullable();
            $table->text('recommendations')->nullable();

            // ภาพถ่ายอุปกรณ์หลังตรวจเสร็จ
            $table->string('photo_path')->nullable();
            $table->string('photo_notes')->nullable();

            $table->timestamps();
        });

        // 4. ตารางการตั้งค่าระบบเครื่องมือแพทย์
        Schema::create('quality_medical_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_medical_inspections');
        Schema::dropIfExists('quality_medical_equipment_profiles');
        Schema::dropIfExists('quality_medical_checklist_templates');
        Schema::dropIfExists('quality_medical_settings');
    }
};
