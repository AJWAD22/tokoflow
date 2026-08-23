<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('type', ['item_discount', 'transaction_discount', 'buy_x_get_y']);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('buy_quantity', 15, 3)->nullable();
            $table->foreignId('bonus_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('bonus_quantity', 15, 3)->nullable();
            $table->enum('discount_type', ['percent', 'amount'])->nullable();
            $table->decimal('discount_value', 15, 2)->nullable();
            $table->decimal('minimum_total', 15, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'is_active', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
