<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_stock_movement_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('movement_id')->index();
            $table->foreignId('item_id')->constrained('pharmacy_items')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id')->nullable()->index();
            $table->string('action', 20); // update | delete | restore
            $table->json('old_values');
            $table->json('new_values')->nullable();
            $table->boolean('stock_synced')->default(true);
            $table->decimal('stock_delta', 14, 2)->default(0);
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('restored_from_log_id')->nullable()->index();
            $table->timestamps();

            $table->index(['item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_stock_movement_logs');
    }
};
