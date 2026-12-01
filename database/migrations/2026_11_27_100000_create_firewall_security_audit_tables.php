<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('firewall_security_audit_runs')) {
            Schema::create('firewall_security_audit_runs', function (Blueprint $table) {
                $table->id();
                $table->string('mode', 32)->default('self_scan');
                $table->string('profile', 24)->default('standard');
                $table->string('status', 24)->default('completed');
                $table->string('triggered_channel', 32)->default('web');
                $table->string('source_ref', 160)->nullable();
                $table->json('summary')->nullable();
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['mode', 'created_at']);
                $table->index(['status', 'created_at']);
            });
        }

        if (! Schema::hasTable('firewall_security_audit_findings')) {
            Schema::create('firewall_security_audit_findings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('run_id')->constrained('firewall_security_audit_runs')->cascadeOnDelete();
                $table->string('fingerprint', 191);
                $table->string('source', 32)->default('self_scan');
                $table->string('verdict', 24)->default('confirmed');
                $table->string('severity', 24)->nullable();
                $table->string('attack_class', 80)->nullable();
                $table->string('title', 255);
                $table->text('description');
                $table->text('root_cause')->nullable();
                $table->string('trust_boundary', 255)->nullable();
                $table->string('affected_surface', 255)->nullable();
                $table->json('trace')->nullable();
                $table->json('evidence')->nullable();
                $table->json('conditions')->nullable();
                $table->json('fortigate_rules')->nullable();
                $table->json('webapp_remediation')->nullable();
                $table->json('ioc_candidates')->nullable();
                $table->string('remediation_status', 24)->default('open');
                $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->text('resolution_note')->nullable();
                $table->timestamps();

                $table->index(['run_id', 'severity']);
                $table->index(['verdict', 'remediation_status']);
                $table->index('fingerprint');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('firewall_security_audit_findings');
        Schema::dropIfExists('firewall_security_audit_runs');
    }
};
