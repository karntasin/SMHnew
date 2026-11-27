<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ipd_form_revisions')) {
            Schema::create('ipd_form_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('form_type', 50)->index(); // admission_note | discharge_summary | future forms
                $table->unsignedBigInteger('form_id')->index();
                $table->string('an', 20)->nullable()->index();
                $table->string('hn', 20)->index();
                $table->unsignedInteger('version_number')->default(1);
                $table->string('action', 30)->default('updated'); // created | updated | restored
                $table->string('change_summary', 500)->nullable();
                $table->json('changed_fields')->nullable();
                $table->json('snapshot_data');
                $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['form_type', 'form_id', 'version_number'], 'ipd_revisions_form_version_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ipd_form_revisions');
    }
};
