<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('mysql')->hasTable('nhso_eclaim_icd101s')) {
            return;
        }

        Schema::connection('mysql')->create('nhso_eclaim_icd101s', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 64)->nullable()->index();
            $table->string('code', 32)->unique();
            $table->text('desc_r')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('sex', 16)->nullable();
            $table->string('ptype', 32)->nullable();
            $table->boolean('valid')->nullable()->index();
            $table->json('raw_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('nhso_eclaim_icd101s');
    }
};
