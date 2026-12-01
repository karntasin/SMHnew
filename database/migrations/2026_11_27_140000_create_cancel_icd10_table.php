<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('mysql')->hasTable('cancel_icd10')) {
            return;
        }

        Schema::connection('mysql')->create('cancel_icd10', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('normalized_code', 16)->index();
            $table->string('name', 200)->nullable()->index();
            $table->char('spclty', 2)->nullable();
            $table->string('tname', 150)->nullable();
            $table->char('code3', 3)->nullable()->index();
            $table->char('code4', 1)->nullable();
            $table->char('code5', 1)->nullable();
            $table->integer('sex')->nullable();
            $table->char('ipd_valid', 1)->nullable();
            $table->char('icd10compat', 1)->nullable();
            $table->char('icd10tmcompat', 1)->nullable();
            $table->char('active_status', 1)->nullable()->index();
            $table->char('hos_guid', 38)->nullable()->index();
            $table->string('hos_guid_ext', 64)->nullable();
            $table->string('codeset', 5)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('cancel_icd10');
    }
};
