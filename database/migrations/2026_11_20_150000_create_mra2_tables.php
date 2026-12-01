<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for MRA2 (Medical Record Audit 2 - 2563).
     */
    public function up(): void
    {
        // 1. Categories
        if (!Schema::hasTable('mra2_categories')) {
            Schema::create('mra2_categories', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40);
                $table->string('audit_type', 10)->default('opd'); // 'opd' | 'ipd'
                $table->string('section_key', 50)->nullable();
                $table->string('name', 255);
                $table->string('name_en', 255)->nullable();
                $table->text('description')->nullable();
                $table->text('hint')->nullable();
                $table->integer('sort_order')->default(0);
                $table->decimal('weight', 4, 2)->default(1.00);
                $table->boolean('is_conditional')->default(false);
                $table->boolean('is_required_section')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['audit_type', 'is_active'], 'mra2_cat_type_active_idx');
            });
        }

        // 2. Criteria
        if (!Schema::hasTable('mra2_criteria')) {
            Schema::create('mra2_criteria', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mra2_category_id')->constrained('mra2_categories')->onDelete('cascade');
                $table->string('code', 50);
                $table->string('group_key', 50)->nullable();
                $table->string('group_title', 150)->nullable();
                $table->text('name');
                $table->string('name_en', 255)->nullable();
                $table->text('description')->nullable();
                $table->text('audit_guide')->nullable();
                $table->string('hosxp_table', 80)->nullable();
                $table->string('hosxp_field', 80)->nullable();
                $table->string('data_type', 20)->default('manual');
                $table->integer('max_score')->default(1);
                $table->integer('sort_order')->default(0);
                $table->boolean('is_required')->default(true);
                $table->boolean('is_bonus')->default(false);
                $table->boolean('is_deduction')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index('code');
                $table->index('mra2_category_id');
            });
        }

        // 3. Audits
        if (!Schema::hasTable('mra2_audits')) {
            Schema::create('mra2_audits', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('vn', 20)->nullable()->index();
                $table->string('an', 20)->nullable()->index();
                $table->string('hn', 20)->index();
                $table->string('cid', 20)->nullable();
                $table->string('patient_name', 150);
                $table->date('birthdate')->nullable();
                $table->string('pttype', 10)->nullable();
                $table->string('pttype_name', 150)->nullable();
                $table->date('visit_date')->nullable()->index();
                $table->time('visit_time')->nullable();
                $table->date('discharge_date')->nullable();
                $table->string('doctor_name', 150)->nullable();
                $table->string('doctor_code', 20)->nullable();
                $table->string('department', 150)->nullable();
                $table->string('department_code', 20)->nullable();
                $table->string('ward_name', 150)->nullable();
                $table->string('ward_code', 20)->nullable();
                $table->text('chief_complaint')->nullable();
                $table->text('pdx')->nullable();
                $table->string('pdx_icd10', 50)->nullable();
                $table->decimal('bp_systolic', 5, 2)->nullable();
                $table->decimal('bp_diastolic', 5, 2)->nullable();
                $table->decimal('pulse', 5, 2)->nullable();
                $table->decimal('temperature', 5, 2)->nullable();
                $table->decimal('respiratory_rate', 5, 2)->nullable();
                $table->foreignId('auditor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('pending');
                $table->string('audit_type', 10)->default('opd'); // 'opd' | 'ipd'
                $table->string('audit_target', 20)->default('internal'); // 'internal' | 'rta' | 'nhso' | 'ha'
                $table->decimal('total_score', 6, 2)->default(0);
                $table->decimal('total_max_score', 6, 2)->default(0);
                $table->decimal('total_obtained_score', 6, 2)->default(0);
                $table->integer('total_items')->default(0);
                $table->integer('correct_items')->default(0);
                $table->decimal('accuracy_percentage', 5, 2)->default(0);
                $table->boolean('final_diagnosis_accuracy')->nullable();
                $table->boolean('coding_accuracy')->nullable();
                $table->text('summary_notes')->nullable();
                $table->timestamp('audited_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('deleted_by_name', 150)->nullable();
                $table->text('delete_reason')->nullable();
            });
        }

        // 4. Audit Details
        if (!Schema::hasTable('mra2_audit_details')) {
            Schema::create('mra2_audit_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mra2_audit_id')->constrained('mra2_audits')->onDelete('cascade');
                $table->foreignId('mra2_criteria_id')->constrained('mra2_criteria')->onDelete('cascade');
                $table->string('category', 255)->nullable();
                $table->string('item_code', 100)->nullable();
                $table->text('item_description')->nullable();
                $table->text('hosxp_value')->nullable();
                $table->integer('max_score')->default(1);
                $table->integer('obtained_score')->default(0);
                $table->boolean('is_correct')->default(false);
                $table->string('result', 20)->default('pending'); // 'pass' | 'fail' | 'na' | 'pending'
                $table->text('correct_value')->nullable();
                $table->string('error_type', 50)->nullable();
                $table->text('auditor_comment')->nullable();
                $table->timestamps();

                $table->index(['mra2_audit_id', 'mra2_criteria_id'], 'mra2_dtl_audit_crit_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mra2_audit_details');
        Schema::dropIfExists('mra2_audits');
        Schema::dropIfExists('mra2_criteria');
        Schema::dropIfExists('mra2_categories');
    }
};
