<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sale_number');
            $table->string('invoice_number')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->enum('status', ['completed', 'returned', 'partially_returned'])->default('completed');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->enum('discount_type', ['percentage', 'fixed'])->nullable();
            $table->decimal('discount_value', 15, 2)->default(0);
            $table->enum('payment_method', ['cash', 'card', 'mobile_money', 'client_credit', 'mixed']);
            $table->decimal('amount_paid', 15, 2);
            $table->decimal('change_amount', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->dateTime('sale_date');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['company_id', 'sale_number']);
            $table->unique(['company_id', 'invoice_number']);
            $table->index(['company_id', 'sale_date']);
            $table->index(['company_id', 'status']);
            $table->index('client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
