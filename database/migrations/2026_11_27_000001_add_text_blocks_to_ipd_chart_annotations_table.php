<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql';

    public function up(): void
    {
        if (
            Schema::connection('mysql')->hasTable('ipd_chart_annotations') &&
            ! Schema::connection('mysql')->hasColumn('ipd_chart_annotations', 'text_blocks_json')
        ) {
            Schema::connection('mysql')->table('ipd_chart_annotations', function (Blueprint $table) {
                $table->json('text_blocks_json')->nullable()->after('strokes_json');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::connection('mysql')->hasTable('ipd_chart_annotations') &&
            Schema::connection('mysql')->hasColumn('ipd_chart_annotations', 'text_blocks_json')
        ) {
            Schema::connection('mysql')->table('ipd_chart_annotations', function (Blueprint $table) {
                $table->dropColumn('text_blocks_json');
            });
        }
    }
};
