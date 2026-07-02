<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('system_quantity');
            $table->integer('physical_quantity')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['inventory_id', 'product_id', 'product_variant_id'], 'inv_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
