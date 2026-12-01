<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // บันทึกตั๋วแจ้งเตือนชั่วคราว สำหรับเปิด Deep link จาก HOSxP
        Schema::create('hosxp_vn_alert_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('vn', 20)->index();
            $table->string('hn', 15)->nullable()->index();
            $table->string('alert_type', 50)->default('clinical_check');
            $table->string('severity', 20)->default('warning'); // info, warning, danger
            $table->string('title', 255);
            $table->text('message');
            $table->text('recommendation')->nullable();
            $table->json('payload')->nullable();
            $table->string('source_host', 50)->nullable();
            $table->string('staff_name', 100)->nullable();
            $table->string('computer_name', 100)->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->string('acknowledged_by', 100)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // บันทึก Log ประวัติการเรียกจาก vn_script แต่ละครั้ง
        Schema::create('hosxp_vn_alert_logs', function (Blueprint $table) {
            $table->id();
            $table->string('vn', 20)->index();
            $table->string('hn', 15)->nullable()->index();
            $table->boolean('has_alert')->default(false);
            $table->string('severity', 20)->nullable();
            $table->string('alert_title', 255)->nullable();
            $table->string('source_host', 50)->nullable();
            $table->string('computer_name', 100)->nullable();
            $table->string('staff_name', 100)->nullable();
            $table->decimal('execution_time_ms', 8, 2)->nullable();
            $table->timestamps();
        });

        // ตารางตั้งค่ากฎแจ้งเตือน vn_script
        Schema::create('hosxp_vn_script_rules', function (Blueprint $table) {
            $table->id();
            $table->string('rule_code', 50)->unique();
            $table->string('name', 255);
            $table->string('category', 50)->default('clinical'); // clinical, right, quality, medication
            $table->string('severity', 20)->default('warning'); // info, warning, danger
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('config')->nullable();
            $table->integer('order_num')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosxp_vn_script_rules');
        Schema::dropIfExists('hosxp_vn_alert_logs');
        Schema::dropIfExists('hosxp_vn_alert_tickets');
    }
};
