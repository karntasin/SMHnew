<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (! Schema::connection('mysql')->hasTable('ipd_chart_annotations')) {
            Schema::connection('mysql')->create('ipd_chart_annotations', function (Blueprint $table) {
                $table->id();
                $table->string('an', 32)->nullable()->index();
                $table->string('hn', 32)->index();
                $table->string('sheet_key', 64);
                $table->json('strokes_json')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['an', 'hn', 'sheet_key'], 'ipd_chart_ann_lookup_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('ipd_chart_annotations');
    }
};
